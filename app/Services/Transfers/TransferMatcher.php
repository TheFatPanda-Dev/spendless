<?php

namespace App\Services\Transfers;

use App\Actions\Transactions\ResolveBankTransactionCategory;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Category;
use App\Models\TransferMatch;
use App\Models\User;
use App\Services\Currency\FreeCurrencyApi;
use App\Services\Reports\MonthlySpending;
use App\Support\Banking\InstitutionLogos;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finds the two sides of a transfer between the user's own accounts: money out of one
 * account and the same money into another a few days apart.
 *
 * - Linked automatically: same currency and amount, at most a day apart, the only
 *   candidate either side has, and both sides look like a transfer (uncategorised,
 *   "Other", or already a transfer).
 * - Suggested for the user to confirm: anything less certain (several candidates,
 *   2 to 3 days apart, a category chosen by hand, or different currencies within
 *   5% of each other at today's rate).
 * - Never again: pairs the user said are not a transfer, or unlinked.
 */
class TransferMatcher
{
    public const AUTO_LINK_DAYS = 1;

    public const SUGGEST_DAYS = 3;

    /** Different currencies: the amounts may differ this much at today's rate. */
    public const FX_TOLERANCE = 0.05;

    private const COLUMNS = ['id', 'bank_account_id', 'amount', 'currency', 'date', 'category_id', 'category_manually_set', 'transfer_account_id'];

    public function __construct(
        private readonly ResolveBankTransactionCategory $resolveCategory,
        private readonly FreeCurrencyApi $currencies,
    ) {}

    /**
     * Link the certain pairs and suggest the likely ones.
     *
     * @return array{linked: int, suggested: int}
     */
    public function match(User $user): array
    {
        $result = ['linked' => 0, 'suggested' => 0];
        $accounts = $this->accounts($user);

        if ($accounts->count() < 2 || ! $this->categories($user)['between'] instanceof Category) {
            return $result;
        }

        $transactions = BankTransaction::query()
            ->whereIn('bank_account_id', $accounts->keys()->all())
            ->whereNull('transfer_partner_id')
            ->where('pending', false)
            ->where('amount', '!=', 0)
            ->where('external_uid', 'not like', 'manual-opening-balance-%')
            ->orderBy('date')
            ->orderBy('id')
            ->get(self::COLUMNS);

        if ($transactions->isEmpty()) {
            return $result;
        }

        $outgoing = $transactions->filter(fn (BankTransaction $transaction): bool => (float) $transaction->amount < 0)->values();
        $incoming = $transactions->filter(fn (BankTransaction $transaction): bool => (float) $transaction->amount > 0)->values();

        $known = TransferMatch::query()
            ->where('user_id', $user->id)
            ->get(['outgoing_transaction_id', 'incoming_transaction_id', 'status'])
            ->mapWithKeys(fn (TransferMatch $match): array => [$match->outgoing_transaction_id.'-'.$match->incoming_transaction_id => $match->status]);

        $rates = $this->currencies->eurPerUnit($transactions->pluck('currency')->filter()->unique()->values()->all());
        $looksLikeTransfer = $this->transferLikeCheck($user);

        // Same currency candidates per side, within the suggestion window.
        $incomingByKey = $incoming->groupBy(fn (BankTransaction $transaction): string => $this->amountKey($transaction));
        $sameCurrency = [];
        $incomingCandidates = [];

        foreach ($outgoing as $out) {
            $key = strtoupper((string) $out->currency).'|'.$this->cents(-(float) $out->amount);

            foreach ($incomingByKey->get($key, collect()) as $in) {
                if ($this->pairAllowed($out, $in, self::SUGGEST_DAYS, $known)) {
                    $sameCurrency[$out->id][] = $in;
                    $incomingCandidates[$in->id][] = $out;
                }
            }
        }

        $linkedIds = [];

        DB::transaction(function () use ($outgoing, $incoming, $sameCurrency, $incomingCandidates, $known, $rates, $accounts, $looksLikeTransfer, $user, &$linkedIds, &$result): void {
            foreach ($outgoing as $out) {
                $candidates = $sameCurrency[$out->id] ?? [];

                if (count($candidates) === 1) {
                    $in = $candidates[0];

                    if (count($incomingCandidates[$in->id] ?? []) === 1
                        && ! isset($linkedIds[$in->id])
                        && $this->daysApart($out, $in) <= self::AUTO_LINK_DAYS
                        && $this->autoLinkable($out, $in, $looksLikeTransfer)) {
                        $this->link($user, $out, $in, confirmedByUser: false);
                        $linkedIds[$out->id] = $linkedIds[$in->id] = true;
                        $result['linked']++;

                        continue;
                    }
                }

                foreach ($candidates as $in) {
                    if (! isset($linkedIds[$in->id])
                        && ($looksLikeTransfer($out) || $looksLikeTransfer($in) || $this->namesOther($out, $in))
                        && $this->suggest($user, $out, $in, $known)) {
                        $result['suggested']++;
                    }
                }
            }

            // Different currencies (Revolut GBP to Revolut EUR): only ever suggested.
            $incomingByDate = $incoming->groupBy(fn (BankTransaction $transaction): string => $transaction->date->toDateString());

            foreach ($outgoing as $out) {
                if (isset($linkedIds[$out->id])) {
                    continue;
                }

                $nearby = collect(range(-self::AUTO_LINK_DAYS, self::AUTO_LINK_DAYS))
                    ->flatMap(fn (int $offset) => $incomingByDate->get($out->date->copy()->addDays($offset)->toDateString(), collect()));

                foreach ($nearby as $in) {
                    if (isset($linkedIds[$in->id])
                        || strtoupper((string) $in->currency) === strtoupper((string) $out->currency)
                        || ! $this->pairAllowed($out, $in, self::AUTO_LINK_DAYS, $known)
                        || ! $this->closeAtTodaysRate($out, $in, $rates)) {
                        continue;
                    }

                    $sameBank = $this->sameBank($accounts->get($out->bank_account_id), $accounts->get($in->bank_account_id));

                    if (($sameBank || $looksLikeTransfer($out) || $looksLikeTransfer($in) || $this->namesOther($out, $in))
                        && $this->suggest($user, $out, $in, $known)) {
                        $result['suggested']++;
                    }
                }
            }
        });

        return $result;
    }

    /**
     * The user picked the other account in the editor. Link the matching transaction on
     * it when there is exactly one, otherwise suggest the candidates.
     *
     * @return 'linked'|'suggested'|'saved'
     */
    public function chooseAccount(User $user, BankTransaction $transaction, ?int $accountId): string
    {
        return DB::transaction(function () use ($user, $transaction, $accountId): string {
            if ($transaction->transfer_partner_id !== null) {
                $partner = $transaction->transferPartner;

                if ($partner instanceof BankTransaction && $partner->bank_account_id === $accountId) {
                    return 'linked';
                }

                $this->unlink($user, $transaction);
                $transaction->refresh();
            }

            $transaction->forceFill(['transfer_account_id' => $accountId])->save();

            TransferMatch::query()
                ->where('status', TransferMatch::STATUS_SUGGESTED)
                ->where(fn ($query) => $query->where('outgoing_transaction_id', $transaction->id)->orWhere('incoming_transaction_id', $transaction->id))
                ->delete();

            if ($accountId === null) {
                return 'saved';
            }

            $outgoingSide = (float) $transaction->amount < 0;
            $rates = $this->currencies->eurPerUnit([$transaction->currency]);

            $candidates = BankTransaction::query()
                ->where('bank_account_id', $accountId)
                ->whereNull('transfer_partner_id')
                ->where('pending', false)
                ->where('amount', $outgoingSide ? '>' : '<', 0)
                ->whereBetween('date', [
                    $transaction->date->copy()->subDays(self::SUGGEST_DAYS)->toDateString(),
                    $transaction->date->copy()->addDays(self::SUGGEST_DAYS)->toDateString(),
                ])
                ->get(self::COLUMNS);

            $rates = [...$rates, ...$this->currencies->eurPerUnit($candidates->pluck('currency')->filter()->unique()->values()->all())];

            $exact = $candidates->filter(fn (BankTransaction $candidate): bool => $this->amountKey($candidate) === strtoupper((string) $transaction->currency).'|'.$this->cents(abs((float) $transaction->amount)))->values();
            $converted = $candidates->filter(fn (BankTransaction $candidate): bool => strtoupper((string) $candidate->currency) !== strtoupper((string) $transaction->currency)
                && $this->daysApart($candidate, $transaction) <= self::AUTO_LINK_DAYS
                && $this->closeAtTodaysRate($outgoingSide ? $transaction : $candidate, $outgoingSide ? $candidate : $transaction, $rates))->values();

            if ($exact->count() === 1) {
                [$out, $in] = $outgoingSide ? [$transaction, $exact->first()] : [$exact->first(), $transaction];
                $this->link($user, $out, $in, confirmedByUser: true);

                return 'linked';
            }

            $suggested = false;

            foreach ($exact->concat($converted) as $candidate) {
                [$out, $in] = $outgoingSide ? [$transaction, $candidate] : [$candidate, $transaction];
                $suggested = $this->suggest($user, $out, $in, collect(), force: true) || $suggested;
            }

            return $suggested ? 'suggested' : 'saved';
        });
    }

    /**
     * Two rows the bank itself says belong together (both sides of a Revolut exchange):
     * link them without asking, unless either side is already linked or the user said
     * this pair is not a transfer.
     */
    public function linkKnownPair(User $user, BankTransaction $out, BankTransaction $in): bool
    {
        if ((float) $out->amount >= 0 || (float) $in->amount <= 0
            || $out->bank_account_id === $in->bank_account_id
            || $out->transfer_partner_id !== null || $in->transfer_partner_id !== null) {
            return false;
        }

        $dismissed = TransferMatch::query()
            ->where('outgoing_transaction_id', $out->id)
            ->where('incoming_transaction_id', $in->id)
            ->where('status', '!=', TransferMatch::STATUS_SUGGESTED)
            ->exists();

        if ($dismissed) {
            return false;
        }

        DB::transaction(fn () => $this->link($user, $out, $in, confirmedByUser: false));

        return true;
    }

    public function confirm(User $user, TransferMatch $match): void
    {
        DB::transaction(function () use ($user, $match): void {
            $out = $match->outgoing()->first();
            $in = $match->incoming()->first();

            if (! $out instanceof BankTransaction || ! $in instanceof BankTransaction) {
                $match->delete();

                return;
            }

            foreach ([$out, $in] as $side) {
                if ($side->transfer_partner_id !== null) {
                    $this->unlink($user, $side);
                    $side->refresh();
                }
            }

            $this->link($user, $out, $in, confirmedByUser: true);
        });
    }

    public function dismiss(TransferMatch $match): void
    {
        $match->forceFill(['status' => TransferMatch::STATUS_DISMISSED])->save();
    }

    /**
     * Undo a link. Neither side is linked or suggested with the other again, and the
     * sides whose category was set automatically are categorised afresh.
     */
    public function unlink(User $user, BankTransaction $transaction): void
    {
        DB::transaction(function () use ($user, $transaction): void {
            $partner = $transaction->transferPartner;
            $sides = array_filter([$transaction, $partner]);

            foreach ($sides as $side) {
                $updates = ['transfer_partner_id' => null, 'transfer_account_id' => null];

                if (! $side->category_manually_set) {
                    $updates['category_id'] = $this->freshCategory($side, $user)?->id;
                }

                $side->forceFill($updates)->save();
            }

            if ($partner instanceof BankTransaction) {
                [$out, $in] = (float) $transaction->amount < 0 ? [$transaction, $partner] : [$partner, $transaction];

                TransferMatch::query()->updateOrCreate(
                    ['outgoing_transaction_id' => $out->id, 'incoming_transaction_id' => $in->id],
                    ['user_id' => $user->id, 'status' => TransferMatch::STATUS_DISMISSED],
                );
            }
        });
    }

    /**
     * Both sides point at each other and become transfers: "Currency Exchange" when the
     * money changed currency inside one bank, "Between My Accounts" otherwise. An
     * automatic link never touches a category chosen by hand, nor one that already is
     * a transfer; a pair the user confirmed always becomes the transfer category.
     */
    private function link(User $user, BankTransaction $out, BankTransaction $in, bool $confirmedByUser): void
    {
        $categories = $this->categories($user);
        $exchange = strtoupper((string) $out->currency) !== strtoupper((string) $in->currency)
            && $this->sameBank(BankAccount::query()->with('connection')->find($out->bank_account_id), BankAccount::query()->with('connection')->find($in->bank_account_id));
        $category = ($exchange ? $categories['exchange'] : null) ?? $categories['between'];
        $transferIds = $this->transferCategoryIds($user);

        foreach ([[$out, $in], [$in, $out]] as [$side, $other]) {
            $updates = [
                'transfer_partner_id' => $other->id,
                'transfer_account_id' => $other->bank_account_id,
            ];

            if ($category instanceof Category) {
                if ($confirmedByUser) {
                    $alreadyTransfer = $side->category_manually_set && in_array($side->category_id, $transferIds, true) && ! $exchange;
                    $updates['category_id'] = $alreadyTransfer ? $side->category_id : $category->id;
                    $updates['category_manually_set'] = true;
                } elseif (! $side->category_manually_set && ! in_array($side->category_id, $transferIds, true)) {
                    $updates['category_id'] = $category->id;
                }
            }

            BankTransaction::query()->whereKey($side->id)->update($updates);
            $side->forceFill($updates)->syncOriginal();
        }

        TransferMatch::query()
            ->where('status', TransferMatch::STATUS_SUGGESTED)
            ->where(fn ($query) => $query
                ->whereIn('outgoing_transaction_id', [$out->id, $in->id])
                ->orWhereIn('incoming_transaction_id', [$out->id, $in->id]))
            ->delete();

        TransferMatch::query()
            ->where('outgoing_transaction_id', $out->id)
            ->where('incoming_transaction_id', $in->id)
            ->delete();
    }

    /**
     * @param  Collection<string, string>  $known
     */
    private function suggest(User $user, BankTransaction $out, BankTransaction $in, Collection $known, bool $force = false): bool
    {
        $key = $out->id.'-'.$in->id;

        if (! $force && $known->has($key)) {
            return false;
        }

        $match = TransferMatch::query()->updateOrCreate(
            ['outgoing_transaction_id' => $out->id, 'incoming_transaction_id' => $in->id],
            ['user_id' => $user->id, 'status' => TransferMatch::STATUS_SUGGESTED],
        );

        $known->put($key, TransferMatch::STATUS_SUGGESTED);

        return $match->wasRecentlyCreated || $match->wasChanged('status');
    }

    /**
     * Different accounts, within the window, not dismissed, and consistent with an
     * account the user already named on either side.
     *
     * @param  Collection<string, string>  $known
     */
    private function pairAllowed(BankTransaction $out, BankTransaction $in, int $days, Collection $known): bool
    {
        return $out->bank_account_id !== $in->bank_account_id
            && $this->daysApart($out, $in) <= $days
            && $known->get($out->id.'-'.$in->id) !== TransferMatch::STATUS_DISMISSED
            && ($out->transfer_account_id === null || $out->transfer_account_id === $in->bank_account_id)
            && ($in->transfer_account_id === null || $in->transfer_account_id === $out->bank_account_id);
    }

    /**
     * Automatic links need both sides to look like a transfer (no category the user
     * chose by hand that says otherwise), or the user to have named the other account.
     *
     * @param  callable(BankTransaction): bool  $looksLikeTransfer
     */
    private function autoLinkable(BankTransaction $out, BankTransaction $in, callable $looksLikeTransfer): bool
    {
        return $this->namesOther($out, $in) || ($looksLikeTransfer($out) && $looksLikeTransfer($in));
    }

    private function namesOther(BankTransaction $out, BankTransaction $in): bool
    {
        return $out->transfer_account_id === $in->bank_account_id || $in->transfer_account_id === $out->bank_account_id;
    }

    /**
     * Uncategorised, filed under the catch-all "Other"/"Other Income", or a transfer
     * already. A transaction categorised by hand counts only when it is a transfer.
     *
     * @return callable(BankTransaction): bool
     */
    private function transferLikeCheck(User $user): callable
    {
        $transferIds = $this->transferCategoryIds($user);
        $fallbackIds = Category::query()
            ->where('user_id', $user->id)
            ->whereIn('name', ['Other', 'Other Income'])
            ->whereNull('parent_id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        return function (BankTransaction $transaction) use ($transferIds, $fallbackIds): bool {
            $categoryId = $transaction->category_id !== null ? (int) $transaction->category_id : null;

            if (in_array($categoryId, $transferIds, true)) {
                return true;
            }

            return ! $transaction->category_manually_set
                && ($categoryId === null || in_array($categoryId, $fallbackIds, true));
        };
    }

    /**
     * @param  array<string, float>  $rates  EUR per unit
     */
    private function closeAtTodaysRate(BankTransaction $out, BankTransaction $in, array $rates): bool
    {
        $outRate = $rates[strtoupper((string) $out->currency)] ?? null;
        $inRate = $rates[strtoupper((string) $in->currency)] ?? null;

        if ($outRate === null || $inRate === null || $outRate <= 0 || $inRate <= 0) {
            return false;
        }

        $sent = abs((float) $out->amount) * $outRate;
        $received = abs((float) $in->amount) * $inRate;

        return $sent > 0 && abs($sent - $received) / $sent <= self::FX_TOLERANCE;
    }

    private function sameBank(?BankAccount $first, ?BankAccount $second): bool
    {
        if (! $first instanceof BankAccount || ! $second instanceof BankAccount) {
            return false;
        }

        if ($first->bank_connection_id === $second->bank_connection_id) {
            return true;
        }

        $firstBank = InstitutionLogos::bankKey($first->connection?->institution_name);

        return $firstBank !== null && $firstBank === InstitutionLogos::bankKey($second->connection?->institution_name);
    }

    private function daysApart(BankTransaction $first, BankTransaction $second): int
    {
        return (int) abs($first->date->diffInDays($second->date));
    }

    private function amountKey(BankTransaction $transaction): string
    {
        return strtoupper((string) $transaction->currency).'|'.$this->cents(abs((float) $transaction->amount));
    }

    private function cents(float $amount): int
    {
        return (int) round($amount * 100);
    }

    private function freshCategory(BankTransaction $transaction, User $user): ?Category
    {
        $fresh = BankTransaction::query()->find($transaction->id) ?? $transaction;

        return ($this->resolveCategory)($fresh, $user);
    }

    /**
     * @return Collection<int, BankAccount>
     */
    private function accounts(User $user): Collection
    {
        return BankAccount::query()
            ->whereIn('id', MonthlySpending::accountIds($user))
            ->with('connection:id,institution_name')
            ->get(['id', 'bank_connection_id', 'currency'])
            ->keyBy('id');
    }

    /**
     * @return list<int>
     */
    private function transferCategoryIds(User $user): array
    {
        return Category::query()
            ->where('user_id', $user->id)
            ->where('type', 'transfer')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @return array{between: Category|null, exchange: Category|null}
     */
    private function categories(User $user): array
    {
        $transfers = Category::query()->where('user_id', $user->id)->where('type', 'transfer')->get();
        $named = fn (string $name): ?Category => $transfers->first(fn (Category $category): bool => $category->name === $name);

        return [
            'between' => $named('Between My Accounts') ?? $named('Transfers') ?? $transfers->firstWhere('parent_id', null),
            'exchange' => $named('Currency Exchange'),
        ];
    }
}
