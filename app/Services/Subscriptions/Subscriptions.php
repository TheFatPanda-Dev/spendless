<?php

namespace App\Services\Subscriptions;

use App\Models\BankTransaction;
use App\Models\Category;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Reports\MonthlySpending;
use App\Support\Categories\CategoryOptions;
use App\Support\Text\SearchText;
use Illuminate\Support\Collection;

/**
 * A user's subscriptions: money out under the Subscriptions category (or one of its
 * subcategories), one entry per payee however many times it was paid. Each starts on
 * its first payment unless the user picked another start, and ends when the user says.
 */
class Subscriptions
{
    public const CATEGORY_NAME = 'Subscriptions';

    /**
     * @return list<array{
     *     key: string,
     *     name: string,
     *     icon: string,
     *     color: string|null,
     *     category: string,
     *     amount: float,
     *     currency: string,
     *     payments: int,
     *     first_paid_on: string,
     *     last_paid_on: string,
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

        $saved = Subscription::query()->where('user_id', $user->id)->get()->keyBy('key');
        $today = now()->toDateString();

        return $this->payments($user, $categories->keys()->all())
            ->groupBy(fn (BankTransaction $transaction): string => self::key($transaction))
            ->reject(fn (Collection $payments, string $key): bool => $key === '')
            ->map(function (Collection $payments, string $key) use ($categories, $saved, $today): array {
                /** @var BankTransaction $latest */
                $latest = $payments->sortByDesc(fn (BankTransaction $transaction): string => $transaction->date->toDateString().'-'.str_pad((string) $transaction->id, 12, '0', STR_PAD_LEFT))->first();
                $first = $payments->min(fn (BankTransaction $transaction): string => $transaction->date->toDateString());
                $category = $categories->get($latest->category_id);
                $dates = $saved->get($key);
                $endsOn = $dates?->ends_on?->toDateString();

                return [
                    'key' => $key,
                    'name' => self::displayName($latest),
                    'icon' => (string) ($category?->icon ?: 'repeat'),
                    'color' => CategoryOptions::tint($category?->color ?: $categories->first(fn (Category $c): bool => $c->parent_id === null)?->color),
                    'category' => (string) ($category?->name ?? self::CATEGORY_NAME),
                    'amount' => round(abs((float) $latest->amount), 2),
                    'currency' => strtoupper((string) ($latest->currency ?: 'EUR')),
                    'payments' => $payments->count(),
                    'first_paid_on' => $first,
                    'last_paid_on' => $latest->date->toDateString(),
                    'starts_on' => $dates?->starts_on?->toDateString() ?? $first,
                    'ends_on' => $endsOn,
                    'ongoing' => $endsOn === null && (bool) $dates?->ongoing,
                    'ended' => $endsOn !== null && $endsOn < $today,
                ];
            })
            ->sortBy([['ended', 'asc'], ['name', 'asc']])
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

        $ended = Subscription::query()
            ->where('user_id', $user->id)
            ->where(fn ($query) => $query->whereNotNull('ends_on')->orWhere('ongoing', true))
            ->pluck('key')
            ->flip();

        return $this->payments($user, $categories->keys()->all())
            ->map(fn (BankTransaction $transaction): string => self::key($transaction))
            ->unique()
            ->reject(fn (string $key): bool => $key === '' || $ended->has($key))
            ->count();
    }

    /**
     * Whether this key belongs to one of the user's subscriptions.
     */
    public function exists(User $user, string $key): bool
    {
        $categories = $this->categories($user);

        return $categories->isNotEmpty() && $this->payments($user, $categories->keys()->all())
            ->contains(fn (BankTransaction $transaction): bool => self::key($transaction) === $key);
    }

    /**
     * The first payment of the subscription with this key.
     */
    public function firstPaidOn(User $user, string $key): ?string
    {
        $categories = $this->categories($user);

        if ($categories->isEmpty()) {
            return null;
        }

        return $this->payments($user, $categories->keys()->all())
            ->filter(fn (BankTransaction $transaction): bool => self::key($transaction) === $key)
            ->min(fn (BankTransaction $transaction): string => $transaction->date->toDateString());
    }

    /**
     * Who was paid, without the reference numbers banks add to each charge
     * ("NETFLIX.COM 4471" and "Netflix.com 9012" are the same subscription).
     */
    public static function key(BankTransaction $transaction): string
    {
        $text = SearchText::normalize(self::label($transaction));

        return (string) str($text)->replaceMatches('/\b\S*\d\S*\b/u', ' ')->squish()->limit(120, '');
    }

    /**
     * The payee as the bank wrote it, minus the per-charge reference numbers.
     */
    private static function displayName(BankTransaction $transaction): string
    {
        $label = self::label($transaction);
        $clean = (string) str($label)->replaceMatches('/(^|\s)\S*\d\S*(?=\s|$)/u', ' ')->squish();

        return $clean !== '' ? $clean : $label;
    }

    private static function label(BankTransaction $transaction): string
    {
        foreach ([$transaction->merchant_name, $transaction->payee, $transaction->name] as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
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
            ->get(['id', 'category_id', 'merchant_name', 'payee', 'name', 'amount', 'currency', 'date']);
    }
}
