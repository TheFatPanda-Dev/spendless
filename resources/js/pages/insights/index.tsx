import { Head, Link } from '@inertiajs/react';
import ArrowDownRight from 'lucide-react/dist/esm/icons/arrow-down-right.js';
import ArrowUpRight from 'lucide-react/dist/esm/icons/arrow-up-right.js';
import ChevronDown from 'lucide-react/dist/esm/icons/chevron-down.js';
import ChevronRight from 'lucide-react/dist/esm/icons/chevron-right.js';
import { useState } from 'react';
import {
    BarChart,
    compactMoney,
    Donut,
    LegendKey,
    LineChart,
    TooltipRow,
} from '@/components/insights-charts';
import {
    categoryColor,
    IconTile,
    MonthPicker,
    PageHeader,
    Panel,
    useDateFormat,
    useLocale,
} from '@/components/kit';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import { dateTextLocale, formatMonth, formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

type Month = { start: string; end: string };

type Category = {
    id: number | null;
    name: string;
    icon: string;
    color?: string | null;
    amount: number;
    previous: number;
    children: Subcategory[];
};

type Subcategory = {
    id: number | null;
    name: string;
    icon: string;
    amount: number;
    previous: number;
};

type Props = {
    month: Month;
    baseCurrency: string;
    totals: {
        spent: number;
        income: number;
        net: number;
        per_day: number;
        days_so_far: number;
        expenses: number;
        previous_spent: number;
        previous_income: number;
        compared_so_far: boolean;
    };
    categories: Category[];
    daily: Array<{
        day: number;
        date: string;
        spent: number;
        cumulative: number | null;
        previous_cumulative: number | null;
    }>;
    trend: Array<{ month: string; spent: number; income: number }>;
    merchants: Array<{
        name: string;
        amount: number;
        count: number;
        icon: string;
        color: string | null;
    }>;
    weekdays: Array<{ weekday: number; amount: number; days: number }>;
    biggest: Array<{
        id: number;
        name: string;
        date: string;
        amount: number;
        category: string;
        icon: string;
        color: string | null;
    }>;
};

const SPENDING = 'var(--negative)';
const INCOME = 'var(--plot)';
const THIS_MONTH = 'var(--plot)';
const LAST_MONTH = 'var(--control)';

function activityHref(
    month: Month,
    extra: Record<string, string | number> = {},
): string {
    const query = new URLSearchParams({
        start_date: month.start,
        end_date: month.end,
        ...Object.fromEntries(
            Object.entries(extra).map(([key, value]) => [key, String(value)]),
        ),
    });

    return `/activity?${query.toString()}`;
}

/** Percentage change, or null when there is nothing to compare with. */
function change(current: number, previous: number): number | null {
    if (previous <= 0.004) {
        return null;
    }

    return Math.round(((current - previous) / previous) * 100);
}

/** "↗ 12% vs Oct": more spending reads rose, less reads green. */
function Change({
    current,
    previous,
    against,
    moreIsGood = false,
    className,
}: {
    current: number;
    previous: number;
    against: string;
    moreIsGood?: boolean;
    className?: string;
}) {
    const percent = change(current, previous);

    if (percent === null) {
        return (
            <span className={cn('text-sm text-muted-foreground', className)}>
                Nothing to compare with {against}
            </span>
        );
    }

    if (percent === 0) {
        return (
            <span className={cn('text-sm text-muted-foreground', className)}>
                Same as {against}
            </span>
        );
    }

    const up = percent > 0;
    const good = percent === 0 ? null : up === moreIsGood;
    const Icon = up ? ArrowUpRight : ArrowDownRight;

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 text-sm',
                good === null
                    ? 'text-muted-foreground'
                    : good
                      ? 'text-positive'
                      : 'text-negative',
                className,
            )}
        >
            {percent !== 0 ? (
                <Icon className="size-4" strokeWidth={1.75} aria-hidden />
            ) : null}
            <span className="amount">{Math.abs(percent)}%</span>
            <span className="text-muted-foreground">
                {percent === 0 ? 'same as' : up ? 'more than' : 'less than'}{' '}
                {against}
            </span>
        </span>
    );
}

function StatTile({
    label,
    value,
    tone,
    children,
}: {
    label: string;
    value: string;
    tone?: string;
    children?: React.ReactNode;
}) {
    return (
        <div className="rounded-card border border-border bg-card p-5 tablet:p-6">
            <p className="text-[15px] text-muted-foreground">{label}</p>
            <p
                className={cn(
                    'mt-1 text-[1.625rem] leading-tight font-light amount tablet:text-[2rem]',
                    tone,
                )}
            >
                {value}
            </p>
            <div className="mt-2 min-h-5">{children}</div>
        </div>
    );
}

/** " · +12% vs Oct" (rose for more spending), or " · new this month". */
function ChangeNote({
    current,
    previous,
    previousMonth,
}: {
    current: number;
    previous: number;
    previousMonth: string;
}) {
    const percent = change(current, previous);

    if (percent === null) {
        return previous <= 0.004 ? <> · new this month</> : null;
    }

    return (
        <>
            {' · '}
            <span
                className={cn(
                    'amount',
                    percent > 0
                        ? 'text-negative'
                        : percent < 0
                          ? 'text-positive'
                          : undefined,
                )}
            >
                {percent > 0 ? '+' : percent < 0 ? '−' : ''}
                {Math.abs(percent)}%
            </span>{' '}
            vs {previousMonth}
        </>
    );
}

/** A category opened up: each subcategory's share of it, then a link to all of it. */
function Subcategories({
    month,
    parent,
    currency,
    previousMonth,
}: {
    month: Month;
    parent: Category & { tint: string };
    currency: string;
    previousMonth: string;
}) {
    const locale = useLocale();
    const max = Math.max(...parent.children.map((child) => child.amount), 0);

    return (
        <div className="mb-2 ml-11 border-l border-border pl-4">
            <ul>
                {parent.children.map((child) => {
                    const body = (
                        <>
                            <span className="min-w-0 flex-1">
                                <span className="flex items-baseline justify-between gap-3">
                                    <span className="truncate text-[15px] text-foreground">
                                        {child.name}
                                    </span>
                                    <span className="shrink-0 text-[15px] amount">
                                        {formatMoney(
                                            child.amount,
                                            currency,
                                            locale,
                                        )}
                                    </span>
                                </span>
                                <span className="mt-1 flex items-center gap-3">
                                    <span className="h-1.5 flex-1 overflow-hidden rounded-full bg-muted">
                                        <span
                                            className="block h-full rounded-full"
                                            style={{
                                                width: `${max > 0 ? Math.max((Math.max(child.amount, 0) / max) * 100, 2) : 0}%`,
                                                backgroundColor: parent.tint,
                                            }}
                                        />
                                    </span>
                                    <span className="shrink-0 text-sm whitespace-nowrap text-muted-foreground">
                                        <span className="amount">
                                            {parent.amount > 0
                                                ? Math.round(
                                                      (child.amount /
                                                          parent.amount) *
                                                          100,
                                                  )
                                                : 0}
                                            %
                                        </span>
                                        <ChangeNote
                                            current={child.amount}
                                            previous={child.previous}
                                            previousMonth={previousMonth}
                                        />
                                    </span>
                                </span>
                            </span>
                        </>
                    );

                    return (
                        <li key={child.id ?? 'general'}>
                            {child.id !== null ? (
                                <Link
                                    href={activityHref(month, {
                                        type: 'expense',
                                        category: child.id,
                                    })}
                                    className="-mx-2 flex min-h-12 items-center rounded-lg px-2 py-1.5 transition-colors hover:bg-muted"
                                >
                                    {body}
                                </Link>
                            ) : (
                                <div
                                    className="flex min-h-12 items-center py-1.5"
                                    title={`Spent on ${parent.name} itself, not in a subcategory`}
                                >
                                    {body}
                                </div>
                            )}
                        </li>
                    );
                })}
            </ul>
            {parent.id !== null ? (
                <Link
                    href={activityHref(month, {
                        type: 'expense',
                        category: parent.id,
                    })}
                    className="mt-1 inline-flex min-h-10 items-center gap-0.5 text-[15px] font-medium text-positive hover:underline"
                >
                    See all {parent.name} expenses
                    <ChevronRight className="size-4" strokeWidth={1.75} />
                </Link>
            ) : null}
        </div>
    );
}

function CategoryBreakdown({
    month,
    categories,
    spent,
    currency,
    previousMonth,
}: {
    month: Month;
    categories: Category[];
    spent: number;
    currency: string;
    previousMonth: string;
}) {
    const locale = useLocale();
    const [active, setActive] = useState<string | null>(null);
    const [expanded, setExpanded] = useState<string[]>([]);
    const toggle = (key: string): void =>
        setExpanded((keys) =>
            keys.includes(key)
                ? keys.filter((item) => item !== key)
                : [...keys, key],
        );
    const keyed = categories.map((category, index) => ({
        ...category,
        key: `${category.id ?? 'none'}-${category.name}`,
        tint: categoryColor(category.color, index, category.id === null),
    }));
    const current = keyed.find((category) => category.key === active) ?? null;
    const total = keyed.reduce((sum, category) => sum + category.amount, 0);
    const share = (amount: number) =>
        total > 0 ? Math.round((amount / total) * 100) : 0;

    return (
        <Panel title="Where it went">
            {keyed.length === 0 ? (
                <p className="text-base text-muted-foreground">
                    No spending this month yet.
                </p>
            ) : (
                <div className="grid grid-cols-[minmax(0,1fr)] items-center gap-6 tablet:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] tablet:gap-8">
                    <Donut
                        parts={keyed.map((category) => ({
                            key: category.key,
                            amount: category.amount,
                            color: category.tint,
                            label: `${category.name} ${formatMoney(category.amount, currency, locale)}`,
                        }))}
                        active={active}
                        onActive={setActive}
                        size={240}
                        centre={
                            current ? (
                                <>
                                    <span className="line-clamp-2 text-sm text-muted-foreground">
                                        {current.name}
                                    </span>
                                    <span className="mt-0.5 text-xl leading-tight font-light amount tablet:text-2xl">
                                        {formatMoney(
                                            current.amount,
                                            currency,
                                            locale,
                                        )}
                                    </span>
                                    <span className="mt-0.5 text-sm text-muted-foreground amount">
                                        {share(current.amount)}%
                                    </span>
                                </>
                            ) : (
                                <>
                                    <span className="text-sm text-muted-foreground">
                                        Spent
                                    </span>
                                    <span className="mt-0.5 text-xl leading-tight font-light amount tablet:text-2xl">
                                        {formatMoney(spent, currency, locale)}
                                    </span>
                                    <span className="mt-0.5 text-sm text-muted-foreground">
                                        {keyed.length}{' '}
                                        {keyed.length === 1
                                            ? 'category'
                                            : 'categories'}
                                    </span>
                                </>
                            )
                        }
                    />
                    <ul className="divide-y divide-border">
                        {keyed.map((category) => {
                            const open = expanded.includes(category.key);
                            const hasChildren = category.children.length > 0;
                            const rowClasses = cn(
                                '-mx-2 flex min-h-12 w-[calc(100%+1rem)] items-center gap-3 rounded-lg px-2 py-1.5 text-left text-base text-foreground transition-colors hover:bg-muted',
                                active === category.key && 'bg-muted',
                            );
                            const rowContent = (
                                <>
                                    <IconTile
                                        icon={category.icon}
                                        tint={category.tint}
                                        size="sm"
                                    />
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate">
                                            {category.name}
                                        </span>
                                        <span className="block text-sm text-muted-foreground">
                                            <span className="amount">
                                                {share(category.amount)}%
                                            </span>
                                            <ChangeNote
                                                current={category.amount}
                                                previous={category.previous}
                                                previousMonth={previousMonth}
                                            />
                                        </span>
                                    </span>
                                    <span className="amount">
                                        {formatMoney(
                                            category.amount,
                                            currency,
                                            locale,
                                        )}
                                    </span>
                                    {hasChildren ? (
                                        <ChevronDown
                                            className={cn(
                                                'size-4 shrink-0 text-muted-foreground transition-transform duration-200',
                                                open && 'rotate-180',
                                            )}
                                            strokeWidth={1.75}
                                            aria-hidden
                                        />
                                    ) : (
                                        <ChevronRight
                                            className="size-4 shrink-0 text-muted-foreground"
                                            strokeWidth={1.75}
                                            aria-hidden
                                        />
                                    )}
                                </>
                            );

                            return (
                                <li
                                    key={category.key}
                                    onMouseEnter={() => setActive(category.key)}
                                    onMouseLeave={() => setActive(null)}
                                >
                                    {hasChildren ? (
                                        <button
                                            type="button"
                                            aria-expanded={open}
                                            onClick={() => toggle(category.key)}
                                            onFocus={() =>
                                                setActive(category.key)
                                            }
                                            onBlur={() => setActive(null)}
                                            className={rowClasses}
                                        >
                                            {rowContent}
                                        </button>
                                    ) : (
                                        <Link
                                            href={activityHref(month, {
                                                type: 'expense',
                                                category: category.id ?? 0,
                                            })}
                                            onFocus={() =>
                                                setActive(category.key)
                                            }
                                            onBlur={() => setActive(null)}
                                            className={rowClasses}
                                        >
                                            {rowContent}
                                        </Link>
                                    )}
                                    {hasChildren && open ? (
                                        <Subcategories
                                            month={month}
                                            parent={category}
                                            currency={currency}
                                            previousMonth={previousMonth}
                                        />
                                    ) : null}
                                </li>
                            );
                        })}
                    </ul>
                </div>
            )}
        </Panel>
    );
}

function Pace({
    daily,
    currency,
    month,
    previousMonth,
}: {
    daily: Props['daily'];
    currency: string;
    month: Month;
    previousMonth: string;
}) {
    const locale = useLocale();
    const dateFormat = useDateFormat();
    const thisMonth = formatMonth(month.start, locale, 'short').split(' ')[0];

    return (
        <Panel
            title="Spending pace"
            action={
                <div className="flex flex-wrap justify-end gap-x-4 gap-y-1">
                    <LegendKey color={THIS_MONTH} label={thisMonth} />
                    <LegendKey
                        color={LAST_MONTH}
                        label={previousMonth}
                        dashed
                    />
                </div>
            }
        >
            <p className="-mt-3 mb-4 text-sm text-muted-foreground">
                Running total by day of the month
            </p>
            <LineChart
                points={daily.map((day) => ({
                    x: day.day,
                    label: formatDate(day.date, dateFormat),
                    values: [day.cumulative, day.previous_cumulative],
                }))}
                series={[
                    { name: thisMonth, color: THIS_MONTH },
                    { name: previousMonth, color: LAST_MONTH, dashed: true },
                ]}
                formatAxis={(value) => compactMoney(value, currency, locale)}
                formatValue={(value) => formatMoney(value, currency, locale)}
            />
        </Panel>
    );
}

function Trend({
    trend,
    month,
    currency,
}: {
    trend: Props['trend'];
    month: Month;
    currency: string;
}) {
    const locale = useLocale();
    const series = [
        { name: 'Spent', color: SPENDING },
        { name: 'Income', color: INCOME },
    ];

    return (
        <Panel
            title="Last 6 months"
            action={
                <div className="flex gap-4">
                    {series.map((item) => (
                        <LegendKey
                            key={item.name}
                            color={item.color}
                            label={item.name}
                        />
                    ))}
                </div>
            }
        >
            <BarChart
                groups={trend.map((row) => ({
                    key: row.month,
                    label: formatMonth(row.month, locale, 'short').split(
                        ' ',
                    )[0],
                    title: formatMonth(row.month, locale, 'long'),
                    values: [row.spent, row.income],
                }))}
                series={series}
                highlight={month.start.slice(0, 8) + '01'}
                formatAxis={(value) => compactMoney(value, currency, locale)}
                formatValue={(value) => formatMoney(value, currency, locale)}
                detail={(index) => {
                    const row = trend[index];

                    return (
                        <div className="mt-1 border-t border-border pt-1">
                            <TooltipRow
                                label="Left over"
                                value={formatMoney(
                                    row.income - row.spent,
                                    currency,
                                    locale,
                                    'always',
                                )}
                            />
                        </div>
                    );
                }}
            />
        </Panel>
    );
}

function Weekdays({
    weekdays,
    currency,
}: {
    weekdays: Props['weekdays'];
    currency: string;
}) {
    const locale = useLocale();
    const name = (weekday: number, style: 'short' | 'long') =>
        new Intl.DateTimeFormat(dateTextLocale(locale), {
            weekday: style,
            timeZone: 'UTC',
        }).format(new Date(Date.UTC(2024, 0, weekday)));
    const average = (row: Props['weekdays'][number]) =>
        row.days > 0 ? row.amount / row.days : 0;
    const busiest = [...weekdays].sort((a, b) => average(b) - average(a))[0];

    return (
        <Panel title="By day of the week">
            <p className="-mt-3 mb-4 text-sm text-muted-foreground">
                {busiest && average(busiest) > 0
                    ? `Average spent on each day. ${name(busiest.weekday, 'long')}s cost the most.`
                    : 'Average spent on each day.'}
            </p>
            <BarChart
                height={200}
                groups={weekdays.map((row) => ({
                    key: String(row.weekday),
                    label: name(row.weekday, 'short'),
                    title: `${name(row.weekday, 'long')}s`,
                    values: [average(row)],
                }))}
                series={[{ name: 'Average', color: 'var(--chart-1)' }]}
                formatAxis={(value) => compactMoney(value, currency, locale)}
                formatValue={(value) => formatMoney(value, currency, locale)}
                detail={(index) => (
                    <TooltipRow
                        label={`Total (${weekdays[index].days} days)`}
                        value={formatMoney(
                            weekdays[index].amount,
                            currency,
                            locale,
                        )}
                    />
                )}
            />
        </Panel>
    );
}

function Merchants({
    merchants,
    currency,
}: {
    merchants: Props['merchants'];
    currency: string;
}) {
    const locale = useLocale();
    const max = Math.max(...merchants.map((merchant) => merchant.amount), 0);

    return (
        <Panel title="Top merchants">
            {merchants.length === 0 ? (
                <p className="text-base text-muted-foreground">
                    No merchants this month yet.
                </p>
            ) : (
                <ul className="space-y-4">
                    {merchants.map((merchant) => (
                        <li
                            key={merchant.name}
                            className="flex items-center gap-3"
                        >
                            <IconTile
                                icon={merchant.icon}
                                tint={merchant.color}
                                size="sm"
                            />
                            <div className="min-w-0 flex-1">
                                <div className="flex items-baseline justify-between gap-3">
                                    <span className="truncate text-base text-foreground">
                                        {merchant.name}
                                    </span>
                                    <span className="shrink-0 text-base amount">
                                        {formatMoney(
                                            merchant.amount,
                                            currency,
                                            locale,
                                        )}
                                    </span>
                                </div>
                                <div className="mt-1.5 flex items-center gap-3">
                                    <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-muted">
                                        <div
                                            className="h-full rounded-full"
                                            style={{
                                                width: `${max > 0 ? Math.max((merchant.amount / max) * 100, 2) : 0}%`,
                                                backgroundColor:
                                                    merchant.color ??
                                                    'var(--chart-1)',
                                            }}
                                        />
                                    </div>
                                    <span className="shrink-0 text-right text-sm whitespace-nowrap text-muted-foreground">
                                        {merchant.count === 1
                                            ? '1 payment'
                                            : `${merchant.count} payments`}
                                    </span>
                                </div>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}

function Biggest({
    biggest,
    currency,
}: {
    biggest: Props['biggest'];
    currency: string;
}) {
    const locale = useLocale();
    const dateFormat = useDateFormat();

    return (
        <Panel title="Biggest expenses">
            {biggest.length === 0 ? (
                <p className="text-base text-muted-foreground">
                    No expenses this month yet.
                </p>
            ) : (
                <ul className="divide-y divide-border">
                    {biggest.map((expense) => (
                        <li
                            key={expense.id}
                            className="flex min-h-14 items-center gap-3 py-1.5"
                        >
                            <IconTile
                                icon={expense.icon}
                                tint={expense.color}
                                size="sm"
                            />
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-base text-foreground">
                                    {expense.name}
                                </span>
                                <span className="block truncate text-sm text-muted-foreground">
                                    {expense.category} ·{' '}
                                    {formatDate(expense.date, dateFormat)}
                                </span>
                            </span>
                            <span className="shrink-0 text-base text-negative amount">
                                {formatMoney(-expense.amount, currency, locale)}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}

export default function Insights(props: Props) {
    const locale = useLocale();
    const { month, baseCurrency: currency, totals } = props;
    const previousMonth = formatMonth(
        props.trend[props.trend.length - 2]?.month ?? month.start,
        locale,
        'short',
    ).split(' ')[0];
    const against = totals.compared_so_far
        ? `this point in ${previousMonth}`
        : previousMonth;

    return (
        <AppLayout>
            <Head title="Insights" />

            <PageHeader
                title="Insights"
                actions={<MonthPicker month={month} quietOnPhone />}
            />

            <div className="space-y-5 desk:space-y-6">
                <div className="grid grid-cols-[repeat(2,minmax(0,1fr))] gap-3 tablet:gap-5 desk:grid-cols-[repeat(4,minmax(0,1fr))] desk:gap-6">
                    <StatTile
                        label="Spent"
                        value={formatMoney(totals.spent, currency, locale)}
                    >
                        <Change
                            current={totals.spent}
                            previous={totals.previous_spent}
                            against={against}
                        />
                    </StatTile>
                    <StatTile
                        label="Income"
                        value={formatMoney(totals.income, currency, locale)}
                    >
                        <Change
                            current={totals.income}
                            previous={totals.previous_income}
                            against={against}
                            moreIsGood
                        />
                    </StatTile>
                    <StatTile
                        label={
                            totals.net < 0
                                ? 'Spent more than earned'
                                : 'Left over'
                        }
                        value={formatMoney(
                            totals.net,
                            currency,
                            locale,
                            'always',
                        )}
                        tone={
                            totals.net < 0 ? 'text-negative' : 'text-positive'
                        }
                    >
                        <span className="text-sm text-muted-foreground">
                            {totals.income > 0
                                ? `${Math.round((Math.max(totals.net, 0) / totals.income) * 100)}% of income kept`
                                : 'Income minus spending'}
                        </span>
                    </StatTile>
                    <StatTile
                        label="Per day"
                        value={formatMoney(totals.per_day, currency, locale)}
                    >
                        <span className="text-sm text-muted-foreground">
                            {totals.expenses}{' '}
                            {totals.expenses === 1 ? 'expense' : 'expenses'}{' '}
                            over {totals.days_so_far}{' '}
                            {totals.days_so_far === 1 ? 'day' : 'days'}
                        </span>
                    </StatTile>
                </div>

                <CategoryBreakdown
                    month={month}
                    categories={props.categories}
                    spent={totals.spent}
                    currency={currency}
                    previousMonth={previousMonth}
                />

                <div className="grid grid-cols-[minmax(0,1fr)] gap-5 desk:grid-cols-[repeat(2,minmax(0,1fr))] desk:gap-6">
                    <Pace
                        daily={props.daily}
                        currency={currency}
                        month={month}
                        previousMonth={previousMonth}
                    />
                    <Trend
                        trend={props.trend}
                        month={month}
                        currency={currency}
                    />
                </div>

                <div className="grid grid-cols-[minmax(0,1fr)] gap-5 desk:grid-cols-[repeat(2,minmax(0,1fr))] desk:gap-6">
                    <Merchants
                        merchants={props.merchants}
                        currency={currency}
                    />
                    <Biggest biggest={props.biggest} currency={currency} />
                </div>

                <Weekdays weekdays={props.weekdays} currency={currency} />

                <div className="flex justify-center">
                    <Link
                        href={activityHref(month, { type: 'expense' })}
                        className="inline-flex min-h-11 items-center gap-0.5 text-[15px] font-medium text-positive hover:underline"
                    >
                        See every expense in{' '}
                        {formatMonth(month.start, locale, 'long')}
                        <ChevronRight className="size-4" strokeWidth={1.75} />
                    </Link>
                </div>
            </div>
        </AppLayout>
    );
}
