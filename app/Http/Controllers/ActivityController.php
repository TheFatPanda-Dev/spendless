<?php

namespace App\Http\Controllers;

use App\Actions\Transactions\ResolveBankTransactionCategory;
use App\Models\BankAccount;
use App\Models\BankConnection;
use App\Models\BankTransaction;
use App\Models\Category;
use App\Services\Reports\MonthlySpending;
use App\Support\Categories\CategoryOptions;
use App\Support\Transactions\TransactionPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every transaction across all wallets for a month, filterable, editable in place.
 */
class ActivityController extends Controller
{
    private const LIMIT = 500;

    public function __invoke(Request $request, ResolveBankTransactionCategory $resolveCategory): Response
    {
        $user = $request->user();
        [$from, $to] = DashboardController::month($request);
        $presenter = new TransactionPresenter($user, $resolveCategory);
        $type = in_array($request->query('type'), ['expense', 'income', 'transfer'], true) ? (string) $request->query('type') : 'all';
        $search = trim((string) $request->query('q', ''));

        $accounts = BankAccount::query()
            ->whereIn('bank_connection_id', $user->bankConnections()
                ->where('status', '!=', BankConnection::STATUS_PENDING)
                ->select('id'))
            ->with('connection:id,provider,institution_name')
            ->orderByRaw("COALESCE(display_name, name, '') asc")
            ->get()
            ->keyBy('id');

        $accountId = $accounts->has($request->integer('account')) ? $request->integer('account') : null;
        $category = $request->filled('category') ? $presenter->categories()->get($request->integer('category')) : null;
        // category=0: spending nothing more specific was found for (no category, or the catch-all "Other").
        $uncategorised = $request->query('category') === '0';
        $fallbackId = MonthlySpending::fallbackCategoryId($presenter->categories());
        $tagId = $request->filled('tag') ? $user->tags()->whereKey($request->integer('tag'))->value('id') : null;

        // Money in under a spending category is money back, which counts with spending.
        $spendingIds = $presenter->categories()->where('type', 'expense')->keys()->map(fn ($id): int => (int) $id)->all() ?: [0];
        // "is not null" keeps uncategorised rows false rather than NULL, so NOT (...) holds.
        $isMoneyBack = 'amount > 0 and category_id is not null and category_id in ('.implode(',', $spendingIds).')';
        // Money moved between your own accounts: neither income nor spending.
        $transferIds = $presenter->categories()->where('type', 'transfer')->keys()->map(fn ($id): int => (int) $id)->all() ?: [0];
        $isTransfer = 'category_id is not null and category_id in ('.implode(',', $transferIds).')';

        $query = BankTransaction::query()
            ->whereIn('bank_account_id', $accountId !== null ? [$accountId] : $accounts->keys()->all())
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->when($type === 'expense', fn ($query) => $query
                ->where(fn ($inner) => $inner->where('amount', '<', 0)->orWhereRaw($isMoneyBack))
                ->whereRaw('not ('.$isTransfer.')'))
            ->when($type === 'income', fn ($query) => $query
                ->where('amount', '>', 0)
                ->whereRaw('not ('.$isMoneyBack.')')
                ->whereRaw('not ('.$isTransfer.')'))
            ->when($type === 'transfer', fn ($query) => $query->whereRaw($isTransfer))
            ->when($category instanceof Category, fn ($query) => $query->whereIn('category_id', $this->withDescendants($category, $presenter)))
            ->when($uncategorised, fn ($query) => $query->where(fn ($inner) => $inner
                ->whereNull('category_id')
                ->when($fallbackId !== null, fn ($either) => $either->orWhere('category_id', $fallbackId))))
            ->when($tagId !== null, fn ($query) => $query->whereHas('tags', fn ($tags) => $tags->whereKey($tagId)))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('merchant_name', 'like', '%'.$search.'%')
                ->orWhere('payee', 'like', '%'.$search.'%')
                ->orWhere('description', 'like', '%'.$search.'%')));

        if ($uncategorised) {
            return $this->renderUncategorised($request, $query, $presenter, $accounts, $fallbackId, [$from, $to], $type, $accountId, $tagId, $search);
        }

        $totals = (clone $query)
            ->selectRaw("currency, sum(case when ({$isTransfer}) then 0 when amount < 0 or ({$isMoneyBack}) then amount else 0 end) as out_total, sum(case when ({$isTransfer}) then 0 when amount > 0 and not ({$isMoneyBack}) then amount else 0 end) as in_total, count(*) as total")
            ->groupBy('currency')
            ->get()
            ->map(fn ($row): array => [
                'currency' => strtoupper((string) ($row->currency ?: 'EUR')),
                'out' => round((float) $row->out_total, 2),
                'in' => round((float) $row->in_total, 2),
                'count' => (int) $row->total,
            ])
            ->values();

        $transactions = $query
            ->with(['tags:id', 'transferPartner'])
            ->latest('date')
            ->latest('id')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (BankTransaction $transaction): array => $presenter->present($transaction, $accounts->get($transaction->bank_account_id)))
            ->values();

        return $this->render($request, $presenter, $accounts, [$from, $to], [
            'type' => $type,
            'account' => $accountId,
            'category' => $category?->id,
            'tag' => $tagId,
            'q' => $search,
        ], $transactions, $totals, $totals->sum('count') > self::LIMIT);
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $month
     * @param  Collection<int, BankAccount>  $accounts
     * @param  array<string, mixed>  $filters
     * @param  Collection<int, array<string, mixed>>  $transactions
     * @param  Collection<int, array<string, mixed>>  $totals
     */
    private function render(Request $request, TransactionPresenter $presenter, Collection $accounts, array $month, array $filters, Collection $transactions, Collection $totals, bool $truncated): Response
    {
        $user = $request->user();
        [$from, $to] = $month;

        return Inertia::render('activity/index', [
            'month' => ['start' => $from->toDateString(), 'end' => $to->toDateString()],
            'filters' => $filters,
            'transactions' => $transactions,
            'transferSuggestions' => $presenter->transferSuggestions(),
            'transferAccounts' => collect($presenter->accountNames())->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values(),
            'truncated' => $truncated,
            'totals' => $totals,
            'accounts' => $accounts->map(fn (BankAccount $account): array => [
                'id' => $account->id,
                'name' => (string) ($account->display_name ?: $account->name),
                'currency' => strtoupper((string) ($account->currency ?: 'EUR')),
            ])->values(),
            'categoryOptions' => $presenter->categoryOptions(),
            'categoryColors' => CategoryOptions::colors(),
            'tags' => $user->tags()->orderBy('name')->get(['id', 'name', 'color']),
            'addTransaction' => [
                'accounts' => $presenter->manualAccounts(),
                'categories' => $presenter->categoryOptions(),
            ],
        ]);
    }

    /**
     * Uncategorised rows: those without a category get one guessed on display, so only the
     * ones still landing on nothing (or the catch-all) are kept, and totals follow the kept rows.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $month
     * @param  Collection<int, BankAccount>  $accounts
     */
    private function renderUncategorised(Request $request, Builder $query, TransactionPresenter $presenter, Collection $accounts, ?int $fallbackId, array $month, string $type, ?int $accountId, ?int $tagId, string $search): Response
    {
        $rows = $query
            ->with(['tags:id', 'transferPartner'])
            ->latest('date')
            ->latest('id')
            ->get()
            ->map(fn (BankTransaction $transaction): array => $presenter->present($transaction, $accounts->get($transaction->bank_account_id)))
            ->filter(fn (array $row): bool => $row['category_id'] === null || $row['category_id'] === $fallbackId)
            ->values();

        $totals = $rows->groupBy('currency')
            ->map(fn (Collection $group, string $currency): array => [
                'currency' => $currency,
                'out' => round((float) $group->where('amount', '<', 0)->sum('amount'), 2),
                'in' => round((float) $group->where('amount', '>', 0)->sum('amount'), 2),
                'count' => $group->count(),
            ])
            ->values();

        return $this->render($request, $presenter, $accounts, $month, [
            'type' => $type,
            'account' => $accountId,
            'category' => 0,
            'tag' => $tagId,
            'q' => $search,
        ], $rows->take(self::LIMIT)->values(), $totals, $rows->count() > self::LIMIT);
    }

    /**
     * @return list<int>
     */
    private function withDescendants(Category $category, TransactionPresenter $presenter): array
    {
        $ids = [$category->id];
        $frontier = [$category->id];

        while ($frontier !== []) {
            $children = $presenter->categories()
                ->filter(fn (Category $candidate): bool => in_array($candidate->parent_id, $frontier, true))
                ->keys()
                ->map(fn ($id): int => (int) $id)
                ->all();
            $frontier = array_values(array_diff($children, $ids));
            $ids = [...$ids, ...$frontier];
        }

        return $ids;
    }
}
