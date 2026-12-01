<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\User;
use App\Services\Reports\MonthlySpending;
use App\Support\Categories\CategoryOptions;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Insights: one month of spending taken apart, by category, by day, by merchant and
 * against the months before it. Everything is in the user's base currency.
 */
class InsightsController extends Controller
{
    private const TREND_MONTHS = 6;

    private const TOP_MERCHANTS = 6;

    private const BIGGEST_EXPENSES = 5;

    /** @var Collection<int, Category>|null */
    private ?Collection $categoriesById = null;

    public function __invoke(Request $request, MonthlySpending $report): Response
    {
        $user = $request->user();
        $this->categoriesById = $user->categories()->get(['id', 'parent_id', 'name', 'icon'])->keyBy('id');
        [$from, $to] = DashboardController::month($request);
        $trendStart = $from->startOfMonth()->subMonthsNoOverflow(self::TREND_MONTHS - 1);
        $previousFrom = $from->startOfMonth()->subMonthNoOverflow();
        $previousTo = $previousFrom->endOfMonth();

        $all = collect($report->lines($user, $trendStart, $to));
        $inRange = fn (CarbonImmutable $start, CarbonImmutable $end): Collection => $all
            ->filter(fn (array $line): bool => $line['date'] >= $start->toDateString() && $line['date'] <= $end->toDateString())
            ->values();

        $current = $inRange($from, $to);
        $previous = $inRange($previousFrom, $previousTo);
        $summary = $report->summarizeLines($user, $current->all());
        $previousSummary = $report->summarizeLines($user, $previous->all());
        $previousByCategory = collect($previousSummary['by_category'])->keyBy(fn (array $row): string => (string) ($row['id'] ?? 0));
        $expenses = $current->where('kind', 'expense')->values();

        $days = (int) $from->diffInDays($to->startOfDay()) + 1;
        $today = CarbonImmutable::today();
        $daysSoFar = $today->between($from, $to) ? (int) $from->diffInDays($today) + 1 : $days;

        $inProgress = $daysSoFar < $days;
        $previousSoFar = $inProgress
            ? $report->summarizeLines($user, $inRange($previousFrom, $previousFrom->addDays($daysSoFar - 1)->min($previousTo))->all())
            : $previousSummary;

        return Inertia::render('insights/index', [
            'month' => ['start' => $from->toDateString(), 'end' => $to->toDateString()],
            'baseCurrency' => $summary['base_currency'],
            'totals' => [
                'spent' => $summary['spent'],
                'income' => $summary['income'],
                'net' => round($summary['income'] - $summary['spent'], 2),
                'per_day' => round($summary['spent'] / max($daysSoFar, 1), 2),
                'days_so_far' => $daysSoFar,
                'expenses' => $expenses->where('amount', '>', 0)->count(),
                // A month still under way is compared with the same days of the month before.
                'previous_spent' => $previousSoFar['spent'],
                'previous_income' => $previousSoFar['income'],
                'compared_so_far' => $inProgress,
            ],
            'categories' => collect($summary['by_category'])
                ->filter(fn (array $row): bool => $row['amount'] > 0.004)
                ->map(fn (array $row): array => [
                    ...$row,
                    'previous' => (float) ($previousByCategory->get((string) ($row['id'] ?? 0))['amount'] ?? 0),
                    'children' => $row['id'] !== null ? $this->subcategories($row['id'], $expenses, $previous->where('kind', 'expense')) : [],
                ])
                ->values(),
            'daily' => $this->daily($from, $days, $current, $previous, $previousFrom),
            'trend' => $this->trend($user, $report, $trendStart, $all),
            'merchants' => $this->merchants($expenses),
            'weekdays' => $this->weekdays($from, $days, $expenses),
            'biggest' => $expenses
                ->sortByDesc('amount')
                ->take(self::BIGGEST_EXPENSES)
                ->map(fn (array $line): array => [
                    'id' => $line['id'],
                    'name' => $line['label'] !== '' ? $line['label'] : 'Transaction',
                    'date' => $line['date'],
                    'amount' => round($line['amount'], 2),
                    'category' => $line['main']?->name ?? 'Uncategorised',
                    'icon' => $line['main']?->icon ?? 'package',
                    'color' => CategoryOptions::tint($line['main']?->color),
                ])
                ->values(),
        ]);
    }

    /**
     * One main category's spending split by its subcategories (deeper ones count with
     * theirs). Spending on the main category itself is the "General" row. Empty when no
     * subcategory had spending this month.
     *
     * @param  Collection<int, array<string, mixed>>  $expenses
     * @param  Collection<int, array<string, mixed>>  $previousExpenses
     * @return list<array{id: int|null, name: string, icon: string, amount: float, previous: float}>
     */
    private function subcategories(int $mainId, Collection $expenses, Collection $previousExpenses): array
    {
        $split = function (Collection $lines) use ($mainId): Collection {
            return $lines
                ->filter(fn (array $line): bool => $line['main']?->id === $mainId)
                ->groupBy(fn (array $line): string => (string) ($this->subcategoryOf($line['category'], $mainId, $line['main'])?->id ?? 0))
                ->map(fn (Collection $group): array => [
                    'category' => $this->subcategoryOf($group->first()['category'], $mainId, $group->first()['main']),
                    'amount' => (float) $group->sum('amount'),
                ]);
        };

        $current = $split($expenses);
        $previous = $split($previousExpenses);

        if ($current->keys()->reject(fn (string $key): bool => $key === '0')->isEmpty()) {
            return [];
        }

        return $current
            ->map(fn (array $row, string $key): array => [
                'id' => $row['category']?->id,
                'name' => $row['category']?->name ?? 'General',
                'icon' => $row['category']?->icon ?? 'package',
                'amount' => round($row['amount'], 2),
                'previous' => round((float) ($previous->get($key)['amount'] ?? 0), 2),
            ])
            ->filter(fn (array $row): bool => abs($row['amount']) > 0.004)
            ->sortByDesc('amount')
            ->values()
            ->all();
    }

    /**
     * The direct child of the main category on the way up from a transaction's category,
     * or null when the transaction sits on the main category itself.
     */
    private function subcategoryOf(?Category $category, int $mainId, ?Category $main): ?Category
    {
        if ($category === null || $category->id === $mainId || $main === null) {
            return null;
        }

        $current = $category;
        $guard = 0;

        while ($current->parent_id !== null && $current->parent_id !== $mainId && $guard++ < 8) {
            $parent = $this->categoriesById?->get($current->parent_id);

            if (! $parent instanceof Category) {
                return null;
            }

            $current = $parent;
        }

        return $current->parent_id === $mainId ? $current : null;
    }

    /**
     * Spending per day of the month, with the running total for this month and last.
     *
     * @param  Collection<int, array<string, mixed>>  $current
     * @param  Collection<int, array<string, mixed>>  $previous
     * @return list<array{day: int, date: string, spent: float, cumulative: float, previous_cumulative: float|null}>
     */
    private function daily(CarbonImmutable $from, int $days, Collection $current, Collection $previous, CarbonImmutable $previousFrom): array
    {
        $byDate = $current->where('kind', 'expense')->groupBy('date')->map(fn (Collection $lines): float => (float) $lines->sum('amount'));
        $previousByDate = $previous->where('kind', 'expense')->groupBy('date')->map(fn (Collection $lines): float => (float) $lines->sum('amount'));
        $previousDays = $previousFrom->daysInMonth;
        $today = CarbonImmutable::today()->toDateString();
        $running = 0.0;
        $previousRunning = 0.0;
        $rows = [];

        for ($index = 0; $index < $days; $index++) {
            $date = $from->addDays($index)->toDateString();
            $spent = (float) ($byDate[$date] ?? 0);
            $running += $spent;
            $previousDate = $previousFrom->addDays($index)->toDateString();
            $previousRunning += $index < $previousDays ? (float) ($previousByDate[$previousDate] ?? 0) : 0;

            $rows[] = [
                'day' => $index + 1,
                'date' => $date,
                'spent' => round($spent, 2),
                // Days still ahead have no running total yet.
                'cumulative' => $date <= $today ? round($running, 2) : null,
                'previous_cumulative' => $index < $previousDays ? round($previousRunning, 2) : null,
            ];
        }

        return $rows;
    }

    /**
     * Spending and income for each of the last months, ending with the one shown.
     *
     * @param  Collection<int, array<string, mixed>>  $lines
     * @return list<array{month: string, spent: float, income: float}>
     */
    private function trend(User $user, MonthlySpending $report, CarbonImmutable $start, Collection $lines): array
    {
        $months = [];

        for ($index = 0; $index < self::TREND_MONTHS; $index++) {
            $month = $start->addMonthsNoOverflow($index);
            $prefix = $month->format('Y-m');
            $summary = $report->summarizeLines($user, $lines
                ->filter(fn (array $line): bool => str_starts_with($line['date'], $prefix))
                ->values()
                ->all());

            $months[] = [
                'month' => $month->toDateString(),
                'spent' => $summary['spent'],
                'income' => $summary['income'],
            ];
        }

        return $months;
    }

    /**
     * Where the money went most: spending grouped by merchant or payee.
     *
     * @param  Collection<int, array<string, mixed>>  $expenses
     * @return list<array{name: string, amount: float, count: int, icon: string, color: string|null}>
     */
    private function merchants(Collection $expenses): array
    {
        return $expenses
            ->filter(fn (array $line): bool => $line['label'] !== '')
            ->groupBy(fn (array $line): string => mb_strtolower($line['label']))
            ->map(function (Collection $lines): array {
                $main = $lines->pluck('main')->filter()->countBy(fn ($category): int => $category->id)->sortDesc()->keys()->first();
                $category = $lines->pluck('main')->filter()->first(fn ($candidate): bool => $candidate->id === $main);

                return [
                    'name' => (string) $lines->first()['label'],
                    'amount' => round((float) $lines->sum('amount'), 2),
                    'count' => $lines->count(),
                    'icon' => $category?->icon ?? 'package',
                    'color' => CategoryOptions::tint($category?->color),
                ];
            })
            ->filter(fn (array $row): bool => $row['amount'] > 0.004)
            ->sortByDesc('amount')
            ->take(self::TOP_MERCHANTS)
            ->values()
            ->all();
    }

    /**
     * Spending per weekday (Monday first), and how many of each weekday the month has.
     *
     * @param  Collection<int, array<string, mixed>>  $expenses
     * @return list<array{weekday: int, amount: float, days: int}>
     */
    private function weekdays(CarbonImmutable $from, int $days, Collection $expenses): array
    {
        $rows = collect(range(1, 7))->mapWithKeys(fn (int $weekday): array => [$weekday => ['weekday' => $weekday, 'amount' => 0.0, 'days' => 0]])->all();

        for ($index = 0; $index < $days; $index++) {
            $rows[$from->addDays($index)->dayOfWeekIso]['days']++;
        }

        foreach ($expenses as $line) {
            $rows[CarbonImmutable::parse($line['date'])->dayOfWeekIso]['amount'] += $line['amount'];
        }

        return collect($rows)->map(fn (array $row): array => [...$row, 'amount' => round($row['amount'], 2)])->values()->all();
    }
}
