import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import {
    HeroFigure,
    Muted,
    PageHeader,
    Panel,
    useDateFormat,
    useLocale,
} from '@/components/kit';
import { Checkbox } from '@/components/ui/checkbox';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import { amountTone, formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

type View = 'si' | 'uk' | 'compare';

type Part = 'hero' | 'rest';

type Tone = 'you' | 'tax' | 'social' | 'employer' | 'other';

type Line = {
    label: string;
    /** YYYY-MM-DD, written after the label in the user's format. */
    date?: string;
    amount: number;
    rate?: number;
    total?: boolean;
    muted?: boolean;
};

type Section = { title: string; tone: Tone | null; lines: Line[] };

type ContributionLine = { label: string; rate: number; amount: number };

type SloveniaInput = {
    mode: 'gross' | 'net';
    amount: number;
    health_contribution_from_target: boolean;
    years_of_service: number;
    seniority_percent: number;
    children: number;
    other_dependants: number;
    meal_per_day: number;
    working_days: number;
    commuting: number;
    company_car: boolean;
    car_value: number;
    car_year: number;
    car_electric: boolean;
    car_short_distance: boolean;
    car_fuel_paid: boolean;
    holiday_allowance: number;
    offer_step: number;
};

type SloveniaResult = {
    currency: string;
    gross: number;
    net: number;
    meal: number;
    commuting: number;
    net_with_allowances: number;
    health_contribution: number;
    payout: number;
    car_benefit: number;
    employee_contributions: number;
    income_tax: number;
    employer_contributions: number;
    monthly_cost: number;
    holiday_allowance: number;
    winter_allowance: number;
    annual_cost: number;
    annual_payout: number;
    employee_share: number;
    below_minimum_base: boolean;
    employee_contribution_lines: ContributionLine[];
    employer_contribution_lines: ContributionLine[];
    sections: Section[];
};

type Offer = {
    amount: number;
    current: boolean;
    gross: number;
    employee_contributions: number;
    income_tax: number;
    allowances: number;
    health_contribution: number;
    payout: number;
    employer_contributions: number;
    monthly_cost: number;
    annual_cost: number;
};

type UnitedKingdomInput = {
    monthly_income: number;
    monthly_expenses: number;
    use_trading_allowance: boolean;
    pension_contributions: number;
    student_loan: string;
    postgraduate_loan: boolean;
    voluntary_class_2: boolean;
    first_year: boolean;
};

type UnitedKingdomResult = {
    currency: string;
    tax_year: string;
    income: number;
    deduction: number;
    profit: number;
    income_tax: number;
    class_4: number;
    class_2: number;
    student_loans: number;
    bill: number;
    payment_on_account: number;
    due_january: number;
    due_january_year: number;
    take_home: number;
    monthly_set_aside: number;
    monthly_take_home: number;
    effective_rate: number;
    sections: Section[];
};

type CountrySide = {
    currency: string;
    gross: number;
    kept: number;
    kept_monthly: number;
    kept_in_euros: number;
    taken_share: number;
    due_january?: number;
    due_january_year?: number;
    parts: Array<{ key: string; label: string; amount: number }>;
};

type Comparison = {
    annual_income: number;
    eur_per_gbp: number;
    income_in_pounds: number;
    slovenia: CountrySide;
    united_kingdom: CountrySide;
    difference: number;
};

type Props = {
    country: View;
    slovenia: {
        input: SloveniaInput;
        result: SloveniaResult;
        offers: { step: number; rows: Offer[]; annual_cost_per_step: number };
        parameters: {
            year: number;
            meal_allowance_limit: number;
            commuting_allowance_minimum: number;
            minimum_wage: number;
            average_monthly_salary: number;
            compulsory_health_contribution: number;
        };
    };
    unitedKingdom: {
        input: UnitedKingdomInput;
        result: UnitedKingdomResult;
        parameters: {
            tax_year: string;
            region: string;
            trading_allowance: number;
            small_profits_threshold: number;
            student_loans: Array<{
                value: string;
                label: string;
                threshold: number;
            }>;
        };
    };
    comparison: {
        input: { annual_income: number };
        result: Comparison;
    };
};

type Draft<T> = { [K in keyof T]: T[K] extends boolean ? boolean : string };

/** One colour per money destination, from the chart series (both themes). */
const TONES: Record<Tone, { fill: string; ink: string; tint: string }> = {
    you: {
        fill: 'bg-chart-1',
        ink: 'text-white',
        tint: 'bg-chart-1/14 dark:bg-chart-1/18',
    },
    tax: {
        fill: 'bg-chart-3',
        ink: 'text-[#3d2600]',
        tint: 'bg-chart-3/14 dark:bg-chart-3/18',
    },
    social: {
        fill: 'bg-chart-4',
        ink: 'text-[#10283a]',
        tint: 'bg-chart-4/14 dark:bg-chart-4/18',
    },
    employer: {
        fill: 'bg-chart-5',
        ink: 'text-[#1f2622]',
        tint: 'bg-chart-5/14 dark:bg-chart-5/18',
    },
    other: {
        fill: 'bg-chart-5',
        ink: 'text-[#1f2622]',
        tint: 'bg-chart-5/14 dark:bg-chart-5/18',
    },
};

const inputClasses =
    'amount h-11 w-full rounded-lg border border-control/70 bg-card px-3.5 text-base text-foreground placeholder:text-muted-foreground aria-invalid:border-destructive';

const selectClasses =
    'h-11 w-full rounded-lg border border-control/70 bg-card px-3 text-[15px] text-foreground';

function toDraft<T extends Record<string, unknown>>(input: T): Draft<T> {
    return Object.fromEntries(
        Object.entries(input).map(([key, value]) => [
            key,
            typeof value === 'boolean' ? value : String(value),
        ]),
    ) as Draft<T>;
}

/** Query values: booleans as 1/0, numbers with a dot, empty numbers as 0. */
function toQuery(
    draft: Record<string, string | boolean>,
): Record<string, string> {
    return Object.fromEntries(
        Object.entries(draft).map(([key, value]) => {
            if (typeof value === 'boolean') {
                return [key, value ? '1' : '0'];
            }

            const cleaned = value.replace(',', '.').replace(/[^\d.a-z_]/gi, '');

            return [key, cleaned === '' ? '0' : cleaned];
        }),
    );
}

function formatRate(rate: number, locale: string): string {
    return `${(rate * 100).toLocaleString(locale, { maximumFractionDigits: 2 })} %`;
}

function Swatch({ tone, className }: { tone: Tone; className?: string }) {
    return (
        <span
            aria-hidden
            className={cn(
                'inline-block size-2.5 shrink-0 rounded-[3px]',
                TONES[tone].fill,
                className,
            )}
        />
    );
}

function Segmented<T extends string>({
    label,
    value,
    options,
    onChange,
}: {
    label: string;
    value: T;
    options: Array<{ value: T; label: string }>;
    onChange: (value: T) => void;
}) {
    return (
        <div
            role="radiogroup"
            aria-label={label}
            className="inline-flex gap-1 rounded-xl border border-border bg-muted/60 p-1"
        >
            {options.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    role="radio"
                    aria-checked={value === option.value}
                    onClick={() => onChange(option.value)}
                    className={cn(
                        'h-9 rounded-lg px-3.5 text-[15px] font-medium transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                        value === option.value
                            ? 'bg-card text-foreground ring-1 ring-border'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {option.label}
                </button>
            ))}
        </div>
    );
}

function Field({
    id,
    label,
    hint,
    error,
    children,
    className,
}: {
    id: string;
    label: string;
    hint?: ReactNode;
    error?: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={className}>
            <label
                htmlFor={id}
                className="mb-1.5 block text-[15px] font-medium text-foreground"
            >
                {label}
            </label>
            {children}
            {hint ? <Muted className="mt-1.5">{hint}</Muted> : null}
            <InputError message={error} className="mt-1.5" />
        </div>
    );
}

function NumberField({
    id,
    label,
    value,
    onChange,
    hint,
    error,
    suffix,
    className,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    hint?: ReactNode;
    error?: string;
    suffix?: string;
    className?: string;
}) {
    return (
        <Field
            id={id}
            label={label}
            hint={hint}
            error={error}
            className={className}
        >
            <div className="relative">
                <input
                    id={id}
                    inputMode="decimal"
                    autoComplete="off"
                    value={value}
                    aria-invalid={error ? true : undefined}
                    onChange={(event) => onChange(event.target.value)}
                    className={cn(inputClasses, suffix && 'pr-12')}
                />
                {suffix ? (
                    <span className="pointer-events-none absolute inset-y-0 right-3.5 flex items-center text-[15px] text-muted-foreground">
                        {suffix}
                    </span>
                ) : null}
            </div>
        </Field>
    );
}

function CheckField({
    id,
    label,
    hint,
    checked,
    disabled,
    onChange,
}: {
    id: string;
    label: string;
    hint?: ReactNode;
    checked: boolean;
    disabled?: boolean;
    onChange: (checked: boolean) => void;
}) {
    return (
        <div className="flex items-start gap-3">
            <Checkbox
                id={id}
                checked={checked}
                disabled={disabled}
                onCheckedChange={(state) => onChange(state === true)}
                className="mt-0.5 size-5"
            />
            <div>
                <label
                    htmlFor={id}
                    className={cn(
                        'text-[15px] text-foreground',
                        disabled && 'text-muted-foreground',
                    )}
                >
                    {label}
                </label>
                {hint ? <Muted className="mt-0.5">{hint}</Muted> : null}
            </div>
        </div>
    );
}

type FlowPart = {
    key: string;
    tone: Tone;
    label: string;
    amount: number;
    note?: string;
};

/**
 * The signature: everything in the total split into coloured segments, one per money
 * destination, with the share printed inside when it fits and a legend of amounts below.
 */
function MoneyFlow({
    parts,
    currency,
    className,
}: {
    parts: FlowPart[];
    currency: string;
    className?: string;
}) {
    const locale = useLocale();
    const shown = parts.filter((part) => part.amount > 0);
    const total = shown.reduce((sum, part) => sum + part.amount, 0);
    const share = (amount: number): number => (total > 0 ? amount / total : 0);

    return (
        <div className={className}>
            <div
                className="flex h-12 gap-[3px] tablet:h-14"
                role="img"
                aria-label={shown
                    .map(
                        (part) =>
                            `${part.label} ${formatRate(share(part.amount), locale)}`,
                    )
                    .join(', ')}
            >
                {shown.map((part) => (
                    <div
                        key={part.key}
                        className={cn(
                            'flex min-w-1.5 items-center overflow-hidden rounded-md px-2.5 text-sm font-medium whitespace-nowrap transition-[flex-grow] duration-300 ease-out first:rounded-l-lg last:rounded-r-lg',
                            TONES[part.tone].fill,
                            TONES[part.tone].ink,
                            share(part.amount) < 0.2 &&
                                'max-tablet:text-transparent',
                        )}
                        style={{ flexGrow: part.amount, flexBasis: 0 }}
                    >
                        {share(part.amount) >= 0.08
                            ? `${Math.round(share(part.amount) * 100)} %`
                            : null}
                    </div>
                ))}
            </div>
            <dl className="mt-4 grid grid-cols-2 gap-x-6 gap-y-3 tablet:grid-cols-4">
                {shown.map((part) => (
                    <div key={part.key} className="min-w-0">
                        <dt className="flex items-start gap-2 text-sm text-hero-muted [&>span:first-child]:mt-1">
                            <Swatch tone={part.tone} />
                            <span className="leading-tight">{part.label}</span>
                        </dt>
                        <dd className="mt-0.5 text-base font-medium amount">
                            {formatMoney(part.amount, currency, locale)}
                        </dd>
                        {part.note ? (
                            <dd className="text-sm text-hero-muted">
                                {part.note}
                            </dd>
                        ) : null}
                    </div>
                ))}
            </dl>
        </div>
    );
}

function Rows({ lines, currency }: { lines: Line[]; currency: string }) {
    const locale = useLocale();
    const dateFormat = useDateFormat();

    return (
        <dl>
            {lines.map((line, index) => (
                <div
                    key={`${line.label}-${index}`}
                    className={cn(
                        'flex items-baseline justify-between gap-4 py-2 text-[15px]',
                        line.total && 'border-t border-border font-medium',
                        line.muted && 'text-muted-foreground',
                    )}
                >
                    <dt
                        className={cn(
                            'min-w-0',
                            !line.muted && 'text-foreground',
                        )}
                    >
                        {line.label}
                        {line.date
                            ? ` ${formatDate(line.date, dateFormat)}`
                            : null}
                        {line.rate !== undefined ? (
                            <span className="ml-2 text-sm text-muted-foreground amount">
                                {formatRate(line.rate, locale)}
                            </span>
                        ) : null}
                    </dt>
                    <dd
                        className={cn(
                            'shrink-0 amount',
                            line.muted
                                ? 'text-muted-foreground'
                                : amountTone(line.amount, false),
                        )}
                    >
                        {formatMoney(line.amount, currency, locale)}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

function ColumnTitle({ tone, children }: { tone: Tone; children: ReactNode }) {
    return (
        <h3 className="mb-2 flex items-center gap-2 text-sm font-medium tracking-[0.08em] text-foreground uppercase">
            <Swatch tone={tone} />
            {children}
        </h3>
    );
}

/** The flow bar again, slim and unlabelled: each section's colour key. */
function KeyBar({
    parts,
    className,
}: {
    parts: FlowPart[];
    className?: string;
}) {
    return (
        <MoneyBar
            className={cn('h-2', className)}
            parts={parts.map((part) => ({
                key: part.key,
                tone: part.tone,
                amount: part.amount,
            }))}
        />
    );
}

/** One tinted block per money destination, keyed by its flow colour. */
function WhereItGoes({
    flow,
    columns,
}: {
    flow: FlowPart[];
    columns: Array<{
        tone: Tone;
        title: string;
        lines: Line[];
        currency: string;
    }>;
}) {
    return (
        <Panel title="Where it goes">
            <KeyBar parts={flow} className="-mt-1 mb-5" />
            <div className="grid gap-3 desk:grid-cols-3">
                {columns.map((column) => (
                    <div
                        key={column.title}
                        className={cn(
                            'min-w-0 rounded-xl px-4 py-3.5',
                            TONES[column.tone].tint,
                        )}
                    >
                        <ColumnTitle tone={column.tone}>
                            {column.title}
                        </ColumnTitle>
                        <Rows lines={column.lines} currency={column.currency} />
                    </div>
                ))}
            </div>
        </Panel>
    );
}

function Breakdown({
    title,
    flow,
    sections,
    currency,
}: {
    title: string;
    flow: FlowPart[];
    sections: Section[];
    currency: string;
}) {
    return (
        <Panel title={title}>
            <KeyBar parts={flow} className="-mt-1 mb-5" />
            <div className="gap-3 desk:columns-2">
                {sections.map((section) => (
                    <div
                        key={section.title}
                        className={cn(
                            'mb-3 break-inside-avoid rounded-xl px-4 py-3.5',
                            section.tone
                                ? TONES[section.tone].tint
                                : 'bg-muted/70',
                        )}
                    >
                        <h3 className="mb-1 flex items-center gap-2 text-sm font-medium tracking-[0.08em] text-foreground uppercase">
                            {section.tone ? (
                                <Swatch tone={section.tone} />
                            ) : null}
                            {section.title}
                        </h3>
                        <Rows lines={section.lines} currency={currency} />
                    </div>
                ))}
            </div>
        </Panel>
    );
}

function HeroSide({
    label,
    value,
    note,
}: {
    label: string;
    value: string;
    note?: string;
}) {
    return (
        <div className="tablet:text-right">
            <p className="text-[15px] text-hero-muted">{label}</p>
            <p className="mt-0.5 text-[1.75rem] leading-tight font-light amount">
                {value}
            </p>
            {note ? (
                <p className="text-sm text-hero-muted amount">{note}</p>
            ) : null}
        </div>
    );
}

function Hero({
    label,
    figure,
    side,
    children,
}: {
    label: string;
    figure: string;
    side: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="rounded-card bg-hero p-5 text-hero-foreground tablet:p-8">
            <div className="flex flex-col gap-4 tablet:flex-row tablet:items-start tablet:justify-between">
                <div className="@container min-w-0 flex-1">
                    <p className="text-lg text-hero-muted">{label}</p>
                    <HeroFigure value={figure} />
                </div>
                {side}
            </div>
            {children}
        </section>
    );
}

function OffersTable({
    flow,
    offers,
    mode,
    step,
    onStep,
}: {
    flow: FlowPart[];
    offers: Props['slovenia']['offers'];
    mode: SloveniaInput['mode'];
    step: string;
    onStep: (step: string) => void;
}) {
    const locale = useLocale();
    const [turnoverShare, setTurnoverShare] = useState('3.5');
    const share = Number(turnoverShare) / 100;
    const euro = (amount: number, sign: 'auto' | 'never' = 'auto'): string =>
        formatMoney(amount, 'EUR', locale, sign);
    const whole = (amount: number): string =>
        euro(amount).replace(/[.,]00(?=\D*$)/, '');
    const compact = (amount: number): string =>
        new Intl.NumberFormat(locale, {
            style: 'currency',
            currency: 'EUR',
            notation: 'compact',
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        }).format(amount);
    const current =
        offers.rows.find((offer) => offer.current) ?? offers.rows[0];
    const rows: Array<{
        label: string;
        tone?: Tone;
        value: (offer: Offer) => number;
        total?: boolean;
        format?: 'compact';
    }> = [
        { label: 'Gross salary', value: (offer) => offer.gross },
        {
            label: 'Your contributions',
            tone: 'social',
            value: (offer) => -offer.employee_contributions,
        },
        {
            label: 'Income tax',
            tone: 'tax',
            value: (offer) => -offer.income_tax,
        },
        { label: 'Meal and commuting', value: (offer) => offer.allowances },
        {
            label: 'Health (OZP)',
            tone: 'social',
            value: (offer) => -offer.health_contribution,
        },
        {
            label: 'To your account',
            tone: 'you',
            value: (offer) => offer.payout,
            total: true,
        },
        {
            label: 'Employer contributions',
            tone: 'employer',
            value: (offer) => offer.employer_contributions,
        },
        {
            label: 'Employer cost a month',
            value: (offer) => offer.monthly_cost,
            total: true,
        },
        {
            label: 'Employer cost a year',
            value: (offer) => offer.annual_cost,
            total: true,
        },
        {
            label: `Turnover to cover it at ${turnoverShare} %`,
            value: (offer) => offer.annual_cost / share,
            format: 'compact',
        },
    ];

    return (
        <Panel
            title="Compare offers"
            action={
                <label className="flex items-center gap-2 text-[15px] text-muted-foreground">
                    Step
                    <select
                        value={step}
                        onChange={(event) => onStep(event.target.value)}
                        className={cn(selectClasses, 'h-10 w-auto')}
                    >
                        {[50, 100, 250, 500].map((value) => (
                            <option key={value} value={String(value)}>
                                {whole(value)}
                            </option>
                        ))}
                    </select>
                </label>
            }
        >
            <KeyBar parts={flow} className="-mt-1 mb-5" />
            <div className="mb-5 grid gap-3 tablet:grid-cols-3">
                <div
                    className={cn(
                        'rounded-xl px-4 py-3.5',
                        TONES.employer.tint,
                    )}
                >
                    <p className="text-sm text-muted-foreground">
                        Your offer costs the employer
                    </p>
                    <p className="mt-1 text-[1.375rem] leading-tight font-light amount">
                        {current ? euro(current.annual_cost) : '–'}
                    </p>
                    <p className="text-sm text-muted-foreground">a year</p>
                </div>
                <div className={cn('rounded-xl px-4 py-3.5', TONES.tax.tint)}>
                    <p className="text-sm text-muted-foreground">
                        Each {whole(offers.step)} step costs
                    </p>
                    <p className="mt-1 text-[1.375rem] leading-tight font-light amount">
                        {euro(offers.annual_cost_per_step)}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        a year more for the employer
                    </p>
                </div>
                <div className={cn('rounded-xl px-4 py-3.5', TONES.you.tint)}>
                    <label
                        htmlFor="turnover-share"
                        className="block text-sm text-muted-foreground"
                    >
                        Project turnover that covers it
                    </label>
                    <p className="mt-1 text-[1.375rem] leading-tight font-light amount">
                        {current ? euro(current.annual_cost / share) : '–'}
                    </p>
                    <p className="flex items-center gap-1.5 text-sm text-muted-foreground">
                        a year at
                        <select
                            id="turnover-share"
                            value={turnoverShare}
                            onChange={(event) =>
                                setTurnoverShare(event.target.value)
                            }
                            className="h-7 rounded-md border border-control/70 bg-card px-1.5 text-sm text-foreground"
                        >
                            {['2.5', '3', '3.5', '4', '5'].map((value) => (
                                <option key={value} value={value}>
                                    {value} %
                                </option>
                            ))}
                        </select>
                        of it
                    </p>
                </div>
            </div>
            <div className="-mx-5 overflow-x-auto px-5 tablet:-mx-6 tablet:px-6">
                <table className="w-full min-w-[38rem] text-[15px]">
                    <caption className="sr-only">
                        {mode === 'net' ? 'Net' : 'Gross'} offers around yours,
                        with the employer's cost
                    </caption>
                    <thead>
                        <tr>
                            <th
                                scope="col"
                                className="py-2 pr-3 text-left font-normal text-muted-foreground"
                            >
                                {mode === 'net' ? 'Net pay' : 'Gross salary'}
                            </th>
                            {offers.rows.map((offer) => (
                                <th
                                    key={offer.amount}
                                    scope="col"
                                    className={cn(
                                        'px-2 py-2 text-right font-medium amount',
                                        offer.current &&
                                            'rounded-t-lg bg-accent text-accent-foreground',
                                    )}
                                >
                                    {whole(offer.amount)}
                                    {offer.current ? (
                                        <span className="block text-xs font-normal">
                                            yours
                                        </span>
                                    ) : null}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr
                                key={row.label}
                                className={cn(
                                    'border-t border-border',
                                    row.total && 'font-medium',
                                )}
                            >
                                <th
                                    scope="row"
                                    className="py-2.5 pr-3 text-left font-[inherit] whitespace-nowrap"
                                >
                                    <span className="flex items-center gap-2">
                                        {row.tone ? (
                                            <Swatch tone={row.tone} />
                                        ) : (
                                            <span
                                                className="w-2.5"
                                                aria-hidden
                                            />
                                        )}
                                        {row.label}
                                    </span>
                                </th>
                                {offers.rows.map((offer) => (
                                    <td
                                        key={offer.amount}
                                        className={cn(
                                            'px-2 py-2.5 text-right amount',
                                            amountTone(row.value(offer), false),
                                            offer.current && 'bg-accent/60',
                                        )}
                                    >
                                        {row.format === 'compact'
                                            ? compact(row.value(offer))
                                            : euro(row.value(offer))}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </Panel>
    );
}

function Notes({ items }: { items: ReactNode[] }) {
    return (
        <Panel title="How this is worked out">
            <ul className="list-disc space-y-1.5 pl-5 text-[15px] text-muted-foreground marker:text-border">
                {items.map((item, index) => (
                    <li key={index}>{item}</li>
                ))}
            </ul>
        </Panel>
    );
}

function SloveniaForm({
    draft,
    set,
    parameters,
    errors,
}: {
    draft: Draft<SloveniaInput>;
    set: <K extends keyof SloveniaInput>(
        key: K,
        value: Draft<SloveniaInput>[K],
    ) => void;
    parameters: Props['slovenia']['parameters'];
    errors: Record<string, string>;
}) {
    const locale = useLocale();
    const euro = (amount: number): string => formatMoney(amount, 'EUR', locale);

    return (
        <div className="space-y-5">
            <div>
                <p className="mb-1.5 text-[15px] font-medium text-foreground">
                    Calculate from
                </p>
                <Segmented
                    label="Calculate from"
                    value={draft.mode as SloveniaInput['mode']}
                    onChange={(mode) => set('mode', mode)}
                    options={[
                        { value: 'net', label: 'Net pay' },
                        { value: 'gross', label: 'Gross salary' },
                    ]}
                />
            </div>
            <NumberField
                id="si-amount"
                label={
                    draft.mode === 'net'
                        ? 'Net pay per month'
                        : 'Gross salary per month'
                }
                value={draft.amount}
                onChange={(value) => set('amount', value)}
                suffix="€"
                error={errors['si.amount']}
                hint={
                    draft.mode === 'net'
                        ? draft.health_contribution_from_target
                            ? 'Net salary with meal and commuting, before the health contribution.'
                            : 'What reaches your account, after the health contribution.'
                        : undefined
                }
            />
            {draft.mode === 'net' ? (
                <CheckField
                    id="si-ozp"
                    label="Health contribution (OZP) comes out of this amount"
                    hint={`${euro(parameters.compulsory_health_contribution)} a month, withheld from net pay.`}
                    checked={draft.health_contribution_from_target}
                    onChange={(checked) =>
                        set('health_contribution_from_target', checked)
                    }
                />
            ) : null}

            <div className="grid grid-cols-2 gap-4 border-t border-border pt-5">
                <NumberField
                    id="si-years"
                    label="Years of service"
                    value={draft.years_of_service}
                    onChange={(value) => set('years_of_service', value)}
                    error={errors['si.years_of_service']}
                />
                <NumberField
                    id="si-seniority"
                    label="Seniority, per year"
                    value={draft.seniority_percent}
                    onChange={(value) => set('seniority_percent', value)}
                    suffix="%"
                    error={errors['si.seniority_percent']}
                />
                <Field id="si-children" label="Dependent children">
                    <select
                        id="si-children"
                        value={draft.children}
                        onChange={(event) =>
                            set('children', event.target.value)
                        }
                        className={selectClasses}
                    >
                        {[0, 1, 2, 3, 4, 5, 6].map((count) => (
                            <option key={count} value={String(count)}>
                                {count === 0 ? 'None' : count}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field id="si-dependants" label="Other dependants">
                    <select
                        id="si-dependants"
                        value={draft.other_dependants}
                        onChange={(event) =>
                            set('other_dependants', event.target.value)
                        }
                        className={selectClasses}
                    >
                        {[0, 1, 2, 3, 4].map((count) => (
                            <option key={count} value={String(count)}>
                                {count === 0 ? 'None' : count}
                            </option>
                        ))}
                    </select>
                </Field>
            </div>

            <div className="grid grid-cols-2 gap-4 border-t border-border pt-5">
                <NumberField
                    id="si-meal"
                    label="Meal per day"
                    value={draft.meal_per_day}
                    onChange={(value) => set('meal_per_day', value)}
                    suffix="€"
                    hint={`Tax-free up to ${euro(parameters.meal_allowance_limit)}.`}
                    error={errors['si.meal_per_day']}
                />
                <NumberField
                    id="si-days"
                    label="Working days"
                    value={draft.working_days}
                    onChange={(value) => set('working_days', value)}
                    error={errors['si.working_days']}
                />
                <NumberField
                    id="si-commuting"
                    label="Commuting a month"
                    value={draft.commuting}
                    onChange={(value) => set('commuting', value)}
                    suffix="€"
                    hint={`${euro(parameters.commuting_allowance_minimum)} is always tax-free.`}
                    error={errors['si.commuting']}
                />
                <NumberField
                    id="si-holiday"
                    label="Holiday allowance"
                    value={draft.holiday_allowance}
                    onChange={(value) => set('holiday_allowance', value)}
                    suffix="€"
                    hint={`A year; tax-free up to ${euro(parameters.average_monthly_salary)}.`}
                    error={errors['si.holiday_allowance']}
                />
            </div>

            <div className="space-y-4 border-t border-border pt-5">
                <CheckField
                    id="si-car"
                    label="Company car for private use"
                    hint="Driving to work and back counts as private use."
                    checked={draft.company_car}
                    onChange={(checked) => set('company_car', checked)}
                />
                {draft.company_car ? (
                    <div className="space-y-4 pl-8">
                        <div className="grid grid-cols-2 gap-4">
                            <NumberField
                                id="si-car-value"
                                label="Price with VAT"
                                value={draft.car_value}
                                onChange={(value) => set('car_value', value)}
                                suffix="€"
                                error={errors['si.car_value']}
                            />
                            <Field id="si-car-year" label="Year of use">
                                <select
                                    id="si-car-year"
                                    value={draft.car_year}
                                    onChange={(event) =>
                                        set('car_year', event.target.value)
                                    }
                                    className={selectClasses}
                                >
                                    {[1, 2, 3, 4, 5, 6, 7, 8, 9].map((year) => (
                                        <option key={year} value={String(year)}>
                                            {year === 9
                                                ? '9th or later'
                                                : `${year}${['st', 'nd', 'rd'][year - 1] ?? 'th'} year`}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        </div>
                        <CheckField
                            id="si-car-electric"
                            label="Electric car"
                            checked={draft.car_electric}
                            onChange={(checked) => set('car_electric', checked)}
                        />
                        <CheckField
                            id="si-car-short"
                            label="Under 500 km of private driving a month"
                            hint="Halves the benefit; needs a logbook."
                            checked={draft.car_short_distance}
                            onChange={(checked) =>
                                set('car_short_distance', checked)
                            }
                        />
                        <CheckField
                            id="si-car-fuel"
                            label="Employer pays fuel for private trips"
                            checked={draft.car_fuel_paid && !draft.car_electric}
                            disabled={draft.car_electric}
                            onChange={(checked) =>
                                set('car_fuel_paid', checked)
                            }
                        />
                    </div>
                ) : null}
            </div>
        </div>
    );
}

function UnitedKingdomForm({
    draft,
    set,
    parameters,
    errors,
}: {
    draft: Draft<UnitedKingdomInput>;
    set: <K extends keyof UnitedKingdomInput>(
        key: K,
        value: Draft<UnitedKingdomInput>[K],
    ) => void;
    parameters: Props['unitedKingdom']['parameters'];
    errors: Record<string, string>;
}) {
    const locale = useLocale();
    const pound = (amount: number): string =>
        formatMoney(amount, 'GBP', locale).replace(/[.,]00(?=\D*$)/, '');

    return (
        <div className="space-y-5">
            <Muted>Sole trader (programmer), {parameters.region}.</Muted>
            <div className="grid grid-cols-2 gap-4">
                <NumberField
                    id="uk-income"
                    label="Income a month"
                    value={draft.monthly_income}
                    onChange={(value) => set('monthly_income', value)}
                    suffix="£"
                    error={errors['uk.monthly_income']}
                />
                <NumberField
                    id="uk-expenses"
                    label="Expenses a month"
                    value={draft.monthly_expenses}
                    onChange={(value) => set('monthly_expenses', value)}
                    suffix="£"
                    error={errors['uk.monthly_expenses']}
                />
            </div>
            <CheckField
                id="uk-trading"
                label={`Use the ${pound(parameters.trading_allowance)} trading allowance instead of expenses`}
                checked={draft.use_trading_allowance}
                onChange={(checked) => set('use_trading_allowance', checked)}
            />
            <UnitedKingdomExtras
                draft={draft}
                set={set}
                parameters={parameters}
                errors={errors}
            />
        </div>
    );
}

/** The UK settings the comparison also uses: pension, student loans, Class 2, first year. */
function UnitedKingdomExtras({
    draft,
    set,
    parameters,
    errors,
}: {
    draft: Draft<UnitedKingdomInput>;
    set: <K extends keyof UnitedKingdomInput>(
        key: K,
        value: Draft<UnitedKingdomInput>[K],
    ) => void;
    parameters: Props['unitedKingdom']['parameters'];
    errors: Record<string, string>;
}) {
    const locale = useLocale();
    const pound = (amount: number): string =>
        formatMoney(amount, 'GBP', locale).replace(/[.,]00(?=\D*$)/, '');

    return (
        <>
            <NumberField
                id="uk-pension"
                label="Personal pension contributions a year"
                value={draft.pension_contributions}
                onChange={(value) => set('pension_contributions', value)}
                suffix="£"
                hint="Gross amount, with basic rate relief added by the provider."
                error={errors['uk.pension_contributions']}
            />
            <div className="space-y-4 border-t border-border pt-5">
                <Field id="uk-student-loan" label="Student loan">
                    <select
                        id="uk-student-loan"
                        value={draft.student_loan}
                        onChange={(event) =>
                            set('student_loan', event.target.value)
                        }
                        className={selectClasses}
                    >
                        <option value="none">None</option>
                        {parameters.student_loans.map((plan) => (
                            <option key={plan.value} value={plan.value}>
                                {plan.label} (over {pound(plan.threshold)})
                            </option>
                        ))}
                    </select>
                </Field>
                <CheckField
                    id="uk-postgraduate"
                    label="Postgraduate loan"
                    checked={draft.postgraduate_loan}
                    onChange={(checked) => set('postgraduate_loan', checked)}
                />
            </div>
            <div className="space-y-4 border-t border-border pt-5">
                <CheckField
                    id="uk-class-2"
                    label="Pay voluntary Class 2 National Insurance"
                    hint={`Only counts when profit is under ${pound(parameters.small_profits_threshold)}.`}
                    checked={draft.voluntary_class_2}
                    onChange={(checked) => set('voluntary_class_2', checked)}
                />
                <CheckField
                    id="uk-first-year"
                    label="First year of self-employment"
                    hint="The first bill comes with the first payment on account for the next year."
                    checked={draft.first_year}
                    onChange={(checked) => set('first_year', checked)}
                />
            </div>
        </>
    );
}

function SloveniaView({
    part,
    slovenia,
    step,
    onStep,
}: {
    part: Part;
    slovenia: Props['slovenia'];
    step: string;
    onStep: (step: string) => void;
}) {
    const locale = useLocale();
    const si = slovenia.result;
    const euro = (amount: number): string =>
        formatMoney(amount, si.currency, locale);

    const otherContributions = si.employee_contribution_lines
        .slice(2)
        .reduce((sum, item) => sum + item.amount, 0);

    const flow: FlowPart[] = [
        {
            key: 'you',
            tone: 'you',
            label: 'To you',
            amount: si.payout,
        },
        {
            key: 'tax',
            tone: 'tax',
            label: 'Income tax',
            amount: si.income_tax,
        },
        {
            key: 'social',
            tone: 'social',
            label: 'Your contributions',
            amount: si.employee_contributions + si.health_contribution,
            note: `with ${euro(si.health_contribution)} OZP`,
        },
        {
            key: 'employer',
            tone: 'employer',
            label: 'Employer contributions',
            amount: si.employer_contributions,
        },
    ];

    if (part === 'hero') {
        return (
            <Hero
                label="To your account each month"
                figure={euro(si.payout)}
                side={
                    <HeroSide
                        label="Employer spends"
                        value={euro(si.monthly_cost)}
                        note={`${euro(si.annual_cost)} a year`}
                    />
                }
            >
                <MoneyFlow
                    className="mt-6 border-t border-hero-foreground/15 pt-6"
                    currency={si.currency}
                    parts={flow}
                />
            </Hero>
        );
    }

    return (
        <>
            {si.below_minimum_base ? (
                <p className="rounded-xl bg-warning-surface px-4 py-3 text-[15px] text-warning">
                    The pay is below the minimum base for contributions, so the
                    employer also pays contributions on the difference.
                </p>
            ) : null}
            <WhereItGoes
                flow={flow}
                columns={[
                    {
                        tone: 'you',
                        title: 'Your pay',
                        currency: si.currency,
                        lines: [
                            { label: 'Gross salary', amount: si.gross },
                            { label: 'Net salary', amount: si.net },
                            {
                                label: 'Meal and commuting',
                                amount: si.meal + si.commuting,
                            },
                            {
                                label: 'Health contribution (OZP)',
                                amount: -si.health_contribution,
                            },
                            {
                                label: 'To your account',
                                amount: si.payout,
                                total: true,
                            },
                        ],
                    },
                    {
                        tone: 'tax',
                        title: 'Taken by the state',
                        currency: si.currency,
                        lines: [
                            {
                                label: 'Pension',
                                amount: -(
                                    si.employee_contribution_lines[0]?.amount ??
                                    0
                                ),
                            },
                            {
                                label: 'Health',
                                amount: -(
                                    si.employee_contribution_lines[1]?.amount ??
                                    0
                                ),
                            },
                            {
                                label: 'Other contributions',
                                amount: -otherContributions,
                            },
                            { label: 'Income tax', amount: -si.income_tax },
                            {
                                label: 'From your gross',
                                amount: -(
                                    si.employee_contributions + si.income_tax
                                ),
                                total: true,
                            },
                        ],
                    },
                    {
                        tone: 'employer',
                        title: 'Employer adds',
                        currency: si.currency,
                        lines: [
                            {
                                label: 'Contributions',
                                amount: si.employer_contributions,
                            },
                            {
                                label: 'Meal and commuting',
                                amount: si.meal + si.commuting,
                            },
                            {
                                label: 'Holiday, a year',
                                amount: si.holiday_allowance,
                                muted: true,
                            },
                            {
                                label: 'Winter, a year',
                                amount: si.winter_allowance,
                                muted: true,
                            },
                            {
                                label: 'Cost a year',
                                amount: si.annual_cost,
                                total: true,
                            },
                        ],
                    },
                ]}
            />
            <OffersTable
                flow={flow}
                offers={slovenia.offers}
                mode={slovenia.input.mode}
                step={step}
                onStep={onStep}
            />
            <Breakdown
                flow={flow}
                title="Full payslip"
                sections={si.sections}
                currency={si.currency}
            />
            <Notes
                items={[
                    `Income tax is withheld monthly at 1/12 of the ${slovenia.parameters.year} scale, with the general allowance and any dependants.`,
                    'Meal and commuting are paid on top of the net salary, free of tax and contributions.',
                    'Holiday and winter allowances are free of tax and contributions within their limits, so they cost the employer exactly what you receive.',
                    `Of everything the employer spends in a year, ${formatRate(si.employee_share, locale)} reaches your account.`,
                    'Company car running costs, equipment and office costs are not included.',
                ]}
            />
        </>
    );
}

function UnitedKingdomView({
    part,
    unitedKingdom,
}: {
    part: Part;
    unitedKingdom: Props['unitedKingdom'];
}) {
    const locale = useLocale();
    const dateFormat = useDateFormat();
    const uk = unitedKingdom.result;
    const pound = (amount: number): string =>
        formatMoney(amount, uk.currency, locale);

    const flow: FlowPart[] = [
        {
            key: 'you',
            tone: 'you',
            label: 'You keep',
            amount: uk.take_home,
        },
        {
            key: 'tax',
            tone: 'tax',
            label: 'Income tax',
            amount: uk.income_tax,
        },
        {
            key: 'social',
            tone: 'social',
            label: 'National Insurance',
            amount: uk.class_4 + uk.class_2,
        },
        {
            key: 'other',
            tone: 'other',
            label: 'Student loans',
            amount: uk.student_loans,
        },
    ];

    if (part === 'hero') {
        return (
            <Hero
                label={`Tax to pay for ${uk.tax_year}`}
                figure={pound(uk.bill)}
                side={
                    <HeroSide
                        label="Left after tax"
                        value={pound(uk.monthly_take_home)}
                        note={`a month · ${pound(uk.take_home)} a year`}
                    />
                }
            >
                <MoneyFlow
                    className="mt-6 border-t border-hero-foreground/15 pt-6"
                    currency={uk.currency}
                    parts={flow}
                />
            </Hero>
        );
    }

    return (
        <>
            <WhereItGoes
                flow={flow}
                columns={[
                    {
                        tone: 'you',
                        title: 'Your profit',
                        currency: uk.currency,
                        lines: [
                            { label: 'Income', amount: uk.income },
                            {
                                label: 'Expenses or allowance',
                                amount: -uk.deduction,
                            },
                            {
                                label: 'Taxable profit',
                                amount: uk.profit,
                                total: true,
                            },
                        ],
                    },
                    {
                        tone: 'tax',
                        title: 'Tax and NI',
                        currency: uk.currency,
                        lines: [
                            { label: 'Income tax', amount: -uk.income_tax },
                            {
                                label: 'National Insurance',
                                amount: -(uk.class_4 + uk.class_2),
                            },
                            ...(uk.student_loans > 0
                                ? [
                                      {
                                          label: 'Student loans',
                                          amount: -uk.student_loans,
                                      },
                                  ]
                                : []),
                            {
                                label: 'Bill for the year',
                                amount: -uk.bill,
                                total: true,
                            },
                        ],
                    },
                    {
                        tone: 'social',
                        title: 'When to pay',
                        currency: uk.currency,
                        lines: [
                            {
                                label: `By ${formatDate(`${uk.due_january_year}-01-31`, dateFormat)}`,
                                amount: uk.due_january,
                            },
                            {
                                label: `By ${formatDate(`${uk.due_january_year}-07-31`, dateFormat)}`,
                                amount: uk.payment_on_account,
                            },
                            {
                                label: 'Set aside a month',
                                amount: uk.monthly_set_aside,
                                total: true,
                            },
                        ],
                    },
                ]}
            />
            <Breakdown
                flow={flow}
                title="Tax calculation"
                sections={uk.sections}
                currency={uk.currency}
            />
            <Notes
                items={[
                    `Income tax and Class 4 National Insurance use the ${uk.tax_year} rates for ${unitedKingdom.parameters.region}; Scotland has its own income tax bands.`,
                    `All of it is paid through Self Assessment, not monthly; ${formatRate(uk.effective_rate, locale)} of your profit goes on tax.`,
                    'When the bill is over £1,000, HMRC also asks for two payments on account towards the next year, each half of this year’s tax and Class 4.',
                    'Income from other jobs, savings or property is not included.',
                ]}
            />
        </>
    );
}

function CountryCard({
    title,
    period,
    band,
    side,
    footnote,
}: {
    title: string;
    period: string;
    band: string;
    side: CountrySide;
    footnote: string;
}) {
    const locale = useLocale();
    const money = (amount: number): string =>
        formatMoney(amount, side.currency, locale);
    const tones: Tone[] = ['social', 'tax', 'other'];
    const partTone = (key: string, index: number): Tone =>
        key === 'income_tax'
            ? 'tax'
            : key === 'contributions' || key === 'national_insurance'
              ? 'social'
              : (tones[index] ?? 'other');

    return (
        <section className="overflow-hidden rounded-card border border-border bg-card">
            <div
                className={cn(
                    'flex items-center justify-between gap-4 px-5 py-4 tablet:px-6',
                    band,
                )}
            >
                <h2 className="text-lg font-medium">{title}</h2>
                <span className="text-[15px] opacity-85">{period}</span>
            </div>
            <div className="p-5 tablet:p-6">
                <div className="@container">
                    <p className="text-[15px] text-muted-foreground">
                        You keep a year
                    </p>
                    <p className="mt-1 text-[length:min(2.75rem,calc(100cqi/8))] leading-none font-light tracking-[-0.02em] whitespace-nowrap amount">
                        {money(side.kept)}
                    </p>
                </div>
                <p className="mt-2 text-[15px] text-muted-foreground">
                    <span className="amount">{money(side.kept_monthly)}</span> a
                    month
                    {side.currency !== 'EUR' ? (
                        <>
                            {' '}
                            ·{' '}
                            <span className="amount">
                                {formatMoney(side.kept_in_euros, 'EUR', locale)}
                            </span>
                        </>
                    ) : null}{' '}
                    ·{' '}
                    <span className="font-medium text-foreground">
                        {formatRate(side.taken_share, locale)}
                    </span>{' '}
                    taken
                </p>
                <MoneyBar
                    parts={[
                        { key: 'kept', tone: 'you' as Tone, amount: side.kept },
                        ...side.parts.map((part, index) => ({
                            key: part.key,
                            tone: partTone(part.key, index),
                            amount: part.amount,
                        })),
                    ]}
                />
                <dl className="mt-3">
                    {side.parts.map((part, index) => (
                        <div
                            key={part.key}
                            className="flex items-baseline justify-between gap-4 py-2 text-[15px]"
                        >
                            <dt className="flex items-center gap-2">
                                <Swatch tone={partTone(part.key, index)} />
                                {part.label}
                            </dt>
                            <dd className="text-negative amount">
                                {money(-part.amount)}
                            </dd>
                        </div>
                    ))}
                    <div className="flex items-baseline justify-between gap-4 border-t border-border py-2 text-[15px] font-medium">
                        <dt className="flex items-center gap-2">
                            <Swatch tone="you" />
                            Kept
                        </dt>
                        <dd className="amount">{money(side.kept)}</dd>
                    </div>
                </dl>
                <Muted className="mt-3">{footnote}</Muted>
            </div>
        </section>
    );
}

function MoneyBar({
    parts,
    className,
}: {
    parts: Array<{ key: string; tone: Tone; amount: number }>;
    className?: string;
}) {
    return (
        <div className={cn('mt-5 flex h-3.5 gap-[3px]', className)} aria-hidden>
            {parts
                .filter((part) => part.amount > 0)
                .map((part) => (
                    <span
                        key={part.key}
                        className={cn(
                            'min-w-1.5 rounded-[4px] transition-[flex-grow] duration-300 ease-out',
                            TONES[part.tone].fill,
                        )}
                        style={{ flexGrow: part.amount, flexBasis: 0 }}
                    />
                ))}
        </div>
    );
}

function CompareView({
    part,
    comparison,
    unitedKingdom,
}: {
    part: Part;
    comparison: Comparison;
    unitedKingdom: Props['unitedKingdom'];
}) {
    const locale = useLocale();
    const dateFormat = useDateFormat();
    const euro = (amount: number): string => formatMoney(amount, 'EUR', locale);
    const ukAhead = comparison.difference >= 0;

    if (part === 'hero') {
        return (
            <Hero
                label={`For ${euro(comparison.annual_income)} a year, ${ukAhead ? 'the UK' : 'Slovenia'} leaves you`}
                figure={`${euro(Math.abs(comparison.difference))} more`}
                side={
                    <HeroSide
                        label="Same income in pounds"
                        value={formatMoney(
                            comparison.income_in_pounds,
                            'GBP',
                            locale,
                        )}
                        note={`at ${comparison.eur_per_gbp.toLocaleString(locale, { maximumFractionDigits: 4 })} € per £, today`}
                    />
                }
            >
                <p className="mt-5 border-t border-hero-foreground/15 pt-4 text-[15px] text-hero-muted">
                    Slovenian employee against UK sole trader: not like for
                    like. The employee also gets paid holiday, sick pay and the
                    employer’s share of social security.
                </p>
            </Hero>
        );
    }

    return (
        <div className="grid gap-5 desk:grid-cols-2 desk:gap-6">
            <CountryCard
                title="Slovenia · employee"
                period="2026"
                band="bg-chart-1 text-white"
                side={comparison.slovenia}
                footnote="Your years of service and dependants apply; meal, commuting and allowances are left out."
            />
            <CountryCard
                title="United Kingdom · sole trader"
                period={unitedKingdom.parameters.tax_year}
                band="bg-[#3d6680] text-white"
                side={comparison.united_kingdom}
                footnote={`Self Assessment; ${formatMoney(comparison.united_kingdom.due_january ?? 0, 'GBP', locale)} due by ${formatDate(`${comparison.united_kingdom.due_january_year}-01-31`, dateFormat)} in the first year. Your own pension, no paid holiday.`}
            />
        </div>
    );
}

export default function SalaryIndex({
    country,
    slovenia,
    unitedKingdom,
    comparison,
}: Props) {
    const locale = useLocale();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [view, setView] = useState<View>(country);
    const [sloveniaDraft, setSloveniaDraft] = useState(() =>
        toDraft(slovenia.input),
    );
    const [unitedKingdomDraft, setUnitedKingdomDraft] = useState(() =>
        toDraft(unitedKingdom.input),
    );
    const [comparisonDraft, setComparisonDraft] = useState(() =>
        toDraft(comparison.input),
    );
    const firstRender = useRef(true);

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;

            return;
        }

        const timer = window.setTimeout(() => {
            router.get(
                '/salary',
                {
                    country: view,
                    si: toQuery(sloveniaDraft),
                    uk: toQuery(unitedKingdomDraft),
                    compare: toQuery(comparisonDraft),
                },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                    only: [
                        'country',
                        'slovenia',
                        'unitedKingdom',
                        'comparison',
                        'errors',
                    ],
                },
            );
        }, 350);

        return () => window.clearTimeout(timer);
    }, [view, sloveniaDraft, unitedKingdomDraft, comparisonDraft]);

    const setSlovenia = <K extends keyof SloveniaInput>(
        key: K,
        value: Draft<SloveniaInput>[K],
    ): void => setSloveniaDraft((draft) => ({ ...draft, [key]: value }));
    const setUnitedKingdom = <K extends keyof UnitedKingdomInput>(
        key: K,
        value: Draft<UnitedKingdomInput>[K],
    ): void => setUnitedKingdomDraft((draft) => ({ ...draft, [key]: value }));

    const viewSwitch = (
        <Segmented
            label="Country"
            value={view}
            onChange={setView}
            options={[
                { value: 'si', label: 'Slovenia' },
                { value: 'uk', label: 'United Kingdom' },
                { value: 'compare', label: 'Compare' },
            ]}
        />
    );

    const renderView = (part: Part): ReactNode =>
        view === 'si' ? (
            <SloveniaView
                part={part}
                slovenia={slovenia}
                step={sloveniaDraft.offer_step}
                onStep={(step) => setSlovenia('offer_step', step)}
            />
        ) : view === 'uk' ? (
            <UnitedKingdomView part={part} unitedKingdom={unitedKingdom} />
        ) : (
            <CompareView
                part={part}
                comparison={comparison.result}
                unitedKingdom={unitedKingdom}
            />
        );

    const descriptions: Record<View, string> = {
        si: `Where every euro of a Slovenian salary goes, with ${slovenia.parameters.year} rates.`,
        uk: `A UK sole trader’s Self Assessment bill for ${unitedKingdom.parameters.tax_year}, from monthly income.`,
        compare: 'The same yearly income, taxed in Slovenia and in the UK.',
    };

    const form =
        view === 'si' ? (
            <SloveniaForm
                draft={sloveniaDraft}
                set={setSlovenia}
                parameters={slovenia.parameters}
                errors={errors}
            />
        ) : view === 'uk' ? (
            <UnitedKingdomForm
                draft={unitedKingdomDraft}
                set={setUnitedKingdom}
                parameters={unitedKingdom.parameters}
                errors={errors}
            />
        ) : (
            <div className="space-y-5">
                <NumberField
                    id="compare-income"
                    label="Income a year"
                    value={comparisonDraft.annual_income}
                    onChange={(value) =>
                        setComparisonDraft({ annual_income: value })
                    }
                    suffix="€"
                    error={errors['compare.annual_income']}
                    hint={`Gross salary in Slovenia, profit in the UK: ${formatMoney(comparison.result.income_in_pounds, 'GBP', locale)}.`}
                />
                <Muted>
                    Slovenia uses your years of service and dependants from the
                    Slovenia tab.
                </Muted>
                <div className="border-t border-border pt-5">
                    <UnitedKingdomExtras
                        draft={unitedKingdomDraft}
                        set={setUnitedKingdom}
                        parameters={unitedKingdom.parameters}
                        errors={errors}
                    />
                </div>
            </div>
        );

    return (
        <AppLayout>
            <Head title="Salary calculation" />

            <PageHeader
                title="Salary calculation"
                description={descriptions[view]}
                actions={<div className="max-tablet:hidden">{viewSwitch}</div>}
            />
            <div className="-mt-2 mb-5 overflow-x-auto tablet:hidden">
                {viewSwitch}
            </div>

            <div className="grid grid-cols-[minmax(0,1fr)] gap-5 desk:grid-cols-[minmax(0,1fr)_minmax(0,23rem)] desk:gap-6">
                <div className="desk:col-start-1 desk:row-start-1">
                    {renderView('hero')}
                </div>
                <Panel
                    title="Your details"
                    className="desk:sticky desk:top-6 desk:col-start-2 desk:row-span-2 desk:row-start-1 desk:self-start"
                >
                    {form}
                </Panel>
                <div className="space-y-5 desk:col-start-1 desk:space-y-6">
                    {renderView('rest')}
                </div>
            </div>
        </AppLayout>
    );
}
