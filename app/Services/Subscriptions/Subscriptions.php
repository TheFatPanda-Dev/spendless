<?php

namespace App\Services\Subscriptions;

use App\Models\BankTransaction;
use App\Models\Category;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Reports\MonthlySpending;
use App\Support\Categories\CategoryOptions;
use Illuminate\Support\Collection;

/**
 * A user's subscriptions: every expense under the Subscriptions category (or one of
 * its subcategories) is its own subscription, since one seller can sell many different
 * services. Each starts on the day it was paid unless the user picked another start,
 * and ends when the user says.
 */
class Subscriptions
{
    public const CATEGORY_NAME = 'Subscriptions';

    /**
     * @return list<array{
     *     id: int,
     *     name: string,
     *     detail: string|null,
     *     icon: string,
     *     color: string|null,
     *     category: string,
     *     amount: float,
     *     currency: string,
     *     paid_on: string,
     *     starts_on: string,
     *     ends_on: string|null,
     *     ongoing: bool,
     *     ended: bool,
     * }>
     */
    public function forUser(User $user): array
    {
        $categories = $this->categories($user);

        if ($categories->isEmpty()) {
            return [];
        }

        $saved = Subscription::query()->where('user_id', $user->id)->get()->keyBy('bank_transaction_id');
        $today = now()->toDateString();
        $mainColor = $categories->first(fn (Category $category): bool => $category->parent_id === null)?->color;

        return $this->payments($user, $categories->keys()->all())
            ->map(function (BankTransaction $transaction) use ($categories, $saved, $today, $mainColor): array {
                $category = $categories->get($transaction->category_id);
                $dates = $saved->get($transaction->id);
                $endsOn = $dates?->ends_on?->toDateString();
                $paidOn = $transaction->date->toDateString();
                $name = self::label($transaction);

                return [
                    'id' => $transaction->id,
                    'name' => $name,
                    'detail' => self::detail($transaction, $name),
                    'icon' => (string) ($category?->icon ?: 'repeat'),
                    'color' => CategoryOptions::tint($category?->color ?: $mainColor),
                    'category' => (string) ($category?->name ?? self::CATEGORY_NAME),
                    'amount' => round(abs((float) $transaction->amount), 2),
                    'currency' => strtoupper((string) ($transaction->currency ?: 'EUR')),
                    'paid_on' => $paidOn,
                    'starts_on' => $dates?->starts_on?->toDateString() ?? $paidOn,
                    'ends_on' => $endsOn,
                    'ongoing' => $endsOn === null && (bool) $dates?->ongoing,
                    'ended' => $endsOn !== null && $endsOn < $today,
                ];
            })
            ->sortBy([['ended', 'asc'], ['paid_on', 'desc'], ['id', 'desc']])
            ->values()
            ->all();
    }

    /**
     * How many subscriptions have no end date yet and aren't marked ongoing (the menu's warning).
     */
    public function missingEndDates(User $user): int
    {
        $categories = $this->categories($user);

        if ($categories->isEmpty()) {
            return 0;
        }

        $settled = Subscription::query()
            ->where('user_id', $user->id)
            ->where(fn ($query) => $query->whereNotNull('ends_on')->orWhere('ongoing', true))
            ->select('bank_transaction_id');

        return BankTransaction::query()
            ->whereIn('bank_account_id', MonthlySpending::accountIds($user))
            ->whereIn('category_id', $categories->keys()->all())
            ->where('amount', '<', 0)
            ->whereNotIn('id', $settled)
            ->count();
    }

    /**
     * Whether this expense is one of the user's subscriptions.
     */
    public function isSubscription(User $user, BankTransaction $transaction): bool
    {
        return (float) $transaction->amount < 0
            && $this->categories($user)->has($transaction->category_id)
            && in_array($transaction->bank_account_id, MonthlySpending::accountIds($user), true);
    }

    /**
     * Who was paid, as the bank wrote it.
     */
    public static function label(BankTransaction $transaction): string
    {
        foreach ([$transaction->merchant_name, $transaction->payee, $transaction->name] as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return self::CATEGORY_NAME;
    }

    /**
     * What was bought, when the bank says more than the payee ("Z2U" / "Spotify Premium 1 month").
     */
    private static function detail(BankTransaction $transaction, string $name): ?string
    {
        foreach ([$transaction->description, $transaction->name] as $value) {
            if (is_string($value) && trim($value) !== '' && mb_strtolower(trim($value)) !== mb_strtolower($name)) {
                return trim($value);
            }
        }

        return null;
    }

    /**
     * The Subscriptions main expense category and its subcategories, by id.
     *
     * @return Collection<int, Category>
     */
    private function categories(User $user): Collection
    {
        $all = $user->categories()->where('type', 'expense')->get(['id', 'parent_id', 'name', 'icon', 'color'])->keyBy('id');
        $mains = $all->filter(fn (Category $category): bool => $category->parent_id === null && $category->name === self::CATEGORY_NAME);

        if ($mains->isEmpty()) {
            return collect();
        }

        $ids = $mains->keys()->map(fn ($id): int => (int) $id)->all();

        // Subcategories, at any depth.
        do {
            $found = $all->filter(fn (Category $category): bool => in_array((int) $category->parent_id, $ids, true) && ! in_array((int) $category->id, $ids, true))
                ->keys()->map(fn ($id): int => (int) $id)->values()->all();
            $ids = [...$ids, ...$found];
        } while ($found !== []);

        return $all->only($ids)->keyBy('id');
    }

    /**
     * @param  list<int>  $categoryIds
     * @return Collection<int, BankTransaction>
     */
    private function payments(User $user, array $categoryIds): Collection
    {
        return BankTransaction::query()
            ->whereIn('bank_account_id', MonthlySpending::accountIds($user))
            ->whereIn('category_id', $categoryIds)
            ->where('amount', '<', 0)
            ->get(['id', 'category_id', 'merchant_name', 'payee', 'name', 'description', 'amount', 'currency', 'date']);
    }
}
