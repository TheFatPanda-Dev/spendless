import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import {
    HeroFigure,
    Muted,
    PageHeader,
    Panel,
    useLocale,
} from '@/components/kit';
import { Checkbox } from '@/components/ui/checkbox';
import AppLayout from '@/layouts/app-layout';
import { amountTone, formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

type Country = 'si' | 'uk';

type Line = {
    label: string;
    amount: number;
    rate?: number;
    total?: boolean;
    muted?: boolean;
};

type Section = { title: string; lines: Line[] };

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
};

type SloveniaResult = {
    currency: string;
    gross: number;
    net: number;
    net_with_allowances: number;
    payout: number;
    car_benefit: number;
    monthly_cost: number;
    annual_cost: number;
    annual_payout: number;
    employee_share: number;
    below_minimum_base: boolean;
    sections: Section[];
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
    profit: number;
    bill: number;
    due_january: number;
    due_january_year: number;
    payment_on_account: number;
    monthly_set_aside: number;
    monthly_take_home: number;
    effective_rate: number;
    class_2_treated_as_paid: boolean;
    sections: Section[];
};

type Props = {
    country: Country;
    slovenia: {
        input: SloveniaInput;
        result: SloveniaResult;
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
};

type Draft<T> = { [K in keyof T]: T[K] extends boolean ? boolean : string };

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
                        'h-9 rounded-lg px-3.5 text-[15px] font-medium transition-colors',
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

function Breakdown({
    sections,
    currency,
}: {
    sections: Section[];
    currency: string;
}) {
    const locale = useLocale();

    return (
        <div className="space-y-7">
            {sections.map((section) => (
                <div key={section.title}>
                    <h3 className="mb-1 text-sm font-medium tracking-[0.1em] text-muted-foreground uppercase">
                        {section.title}
                    </h3>
                    <dl>
                        {section.lines.map((line, index) => (
                            <div
                                key={`${line.label}-${index}`}
                                className={cn(
                                    'flex items-baseline justify-between gap-4 py-2 text-[15px]',
                                    line.total &&
                                        'border-t border-border font-medium text-foreground',
                                    line.muted && 'text-muted-foreground',
                                )}
                            >
                                <dt
                                    className={cn(
                                        'min-w-0',
                                        !line.total &&
                                            !line.muted &&
                                            'text-foreground',
                                    )}
                                >
                                    {line.label}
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
                </div>
            ))}
        </div>
    );
}

function HeroStat({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <p className="text-[15px] text-hero-muted">{label}</p>
            <p className="mt-1 text-[1.375rem] leading-tight font-light amount tablet:text-[1.75rem]">
                {value}
            </p>
        </div>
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
                            ? 'Net salary with meal and commuting allowances, before the health contribution.'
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
                    label="Meal allowance per day"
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
                    label="Commuting per month"
                    value={draft.commuting}
                    onChange={(value) => set('commuting', value)}
                    suffix="€"
                    hint={`At least ${euro(parameters.commuting_allowance_minimum)} is tax-free.`}
                    error={errors['si.commuting']}
                />
                <NumberField
                    id="si-holiday"
                    label="Holiday allowance per year"
                    value={draft.holiday_allowance}
                    onChange={(value) => set('holiday_allowance', value)}
                    suffix="€"
                    hint={`At least ${euro(parameters.minimum_wage)}; tax-free up to ${euro(parameters.average_monthly_salary)}.`}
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
                                label="Purchase price with VAT"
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
        formatMoney(amount, 'GBP', locale).replace(/\.00$/, '');

    return (
        <div className="space-y-5">
            <Muted>Sole trader (programmer), {parameters.region}.</Muted>
            <div className="grid grid-cols-2 gap-4">
                <NumberField
                    id="uk-income"
                    label="Income per month"
                    value={draft.monthly_income}
                    onChange={(value) => set('monthly_income', value)}
                    suffix="£"
                    error={errors['uk.monthly_income']}
                />
                <NumberField
                    id="uk-expenses"
                    label="Expenses per month"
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
            <NumberField
                id="uk-pension"
                label="Personal pension contributions per year"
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
                    hint={`Only counts when profit is under ${pound(parameters.small_profits_threshold)}; above it your record is protected anyway.`}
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
        </div>
    );
}

export default function SalaryIndex({
    country,
    slovenia,
    unitedKingdom,
}: Props) {
    const locale = useLocale();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [activeCountry, setActiveCountry] = useState<Country>(country);
    const [sloveniaDraft, setSloveniaDraft] = useState(() =>
        toDraft(slovenia.input),
    );
    const [unitedKingdomDraft, setUnitedKingdomDraft] = useState(() =>
        toDraft(unitedKingdom.input),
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
                    country: activeCountry,
                    si: toQuery(sloveniaDraft),
                    uk: toQuery(unitedKingdomDraft),
                },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                    only: ['country', 'slovenia', 'unitedKingdom', 'errors'],
                },
            );
        }, 350);

        return () => window.clearTimeout(timer);
    }, [activeCountry, sloveniaDraft, unitedKingdomDraft]);

    const setSlovenia = <K extends keyof SloveniaInput>(
        key: K,
        value: Draft<SloveniaInput>[K],
    ): void => setSloveniaDraft((draft) => ({ ...draft, [key]: value }));
    const setUnitedKingdom = <K extends keyof UnitedKingdomInput>(
        key: K,
        value: Draft<UnitedKingdomInput>[K],
    ): void => setUnitedKingdomDraft((draft) => ({ ...draft, [key]: value }));

    const si = slovenia.result;
    const uk = unitedKingdom.result;

    const countrySwitch = (
        <Segmented
            label="Country"
            value={activeCountry}
            onChange={setActiveCountry}
            options={[
                { value: 'si', label: 'Slovenia' },
                { value: 'uk', label: 'United Kingdom' },
            ]}
        />
    );

    const hero =
        activeCountry === 'si' ? (
            <section className="rounded-card bg-hero p-5 text-hero-foreground tablet:p-8">
                <div className="@container">
                    <p className="text-lg text-hero-muted">
                        Paid to your account each month
                    </p>
                    <HeroFigure
                        value={formatMoney(si.payout, si.currency, locale)}
                    />
                </div>
                <div className="mt-5 grid grid-cols-2 gap-6 border-t border-hero-foreground/15 pt-4 tablet:mt-7 tablet:grid-cols-3 tablet:pt-5">
                    <HeroStat
                        label="Gross salary"
                        value={formatMoney(si.gross, si.currency, locale)}
                    />
                    <HeroStat
                        label="Employer cost a month"
                        value={formatMoney(
                            si.monthly_cost,
                            si.currency,
                            locale,
                        )}
                    />
                    <HeroStat
                        label="Employer cost a year"
                        value={formatMoney(si.annual_cost, si.currency, locale)}
                    />
                </div>
            </section>
        ) : (
            <section className="rounded-card bg-hero p-5 text-hero-foreground tablet:p-8">
                <div className="@container">
                    <p className="text-lg text-hero-muted">
                        Tax to pay for {unitedKingdom.parameters.tax_year}
                    </p>
                    <HeroFigure
                        value={formatMoney(uk.bill, uk.currency, locale)}
                    />
                </div>
                <div className="mt-5 grid grid-cols-2 gap-6 border-t border-hero-foreground/15 pt-4 tablet:mt-7 tablet:grid-cols-3 tablet:pt-5">
                    <HeroStat
                        label={`Due by 31 January ${uk.due_january_year}`}
                        value={formatMoney(uk.due_january, uk.currency, locale)}
                    />
                    <HeroStat
                        label="Set aside a month"
                        value={formatMoney(
                            uk.monthly_set_aside,
                            uk.currency,
                            locale,
                        )}
                    />
                    <HeroStat
                        label="Left after tax a month"
                        value={formatMoney(
                            uk.monthly_take_home,
                            uk.currency,
                            locale,
                        )}
                    />
                </div>
            </section>
        );

    const details =
        activeCountry === 'si' ? (
            <>
                {si.below_minimum_base ? (
                    <p className="rounded-xl bg-warning-surface px-4 py-3 text-[15px] text-warning">
                        The pay is below the minimum base for contributions, so
                        the employer also pays contributions on the difference.
                    </p>
                ) : null}
                <Panel title="Payslip">
                    <Breakdown sections={si.sections} currency={si.currency} />
                </Panel>
                <Panel title="How this is worked out">
                    <ul className="list-disc space-y-1.5 pl-5 text-[15px] text-muted-foreground">
                        <li>
                            Income tax is withheld monthly at 1/12 of the{' '}
                            {slovenia.parameters.year} scale with the general
                            allowance and any dependants.
                        </li>
                        <li>
                            Meal and commuting allowances are paid on top of the
                            net salary, free of tax and contributions.
                        </li>
                        <li>
                            The holiday and winter allowances are free of tax
                            and contributions within their limits, so they cost
                            the employer exactly what you receive.
                        </li>
                        <li>
                            Of everything the employer spends in a year,{' '}
                            {formatRate(si.employee_share, locale)} reaches your
                            account.
                        </li>
                        <li>
                            Company car running costs, equipment and office
                            costs are not included.
                        </li>
                    </ul>
                </Panel>
            </>
        ) : (
            <>
                <Panel title="Tax calculation">
                    <Breakdown sections={uk.sections} currency={uk.currency} />
                </Panel>
                <Panel title="How this is worked out">
                    <ul className="list-disc space-y-1.5 pl-5 text-[15px] text-muted-foreground">
                        <li>
                            Income tax and Class 4 National Insurance use the{' '}
                            {unitedKingdom.parameters.tax_year} rates for{' '}
                            {unitedKingdom.parameters.region}. Scotland has its
                            own income tax bands.
                        </li>
                        <li>
                            All of it is paid through Self Assessment, not
                            monthly; {formatRate(uk.effective_rate, locale)} of
                            your profit goes on tax.
                        </li>
                        <li>
                            When the bill is over £1,000, HMRC also asks for two
                            payments on account towards the next year, each half
                            of this year's tax and Class 4.
                        </li>
                        <li>
                            Income from other jobs, savings or property is not
                            included.
                        </li>
                    </ul>
                </Panel>
            </>
        );

    return (
        <AppLayout>
            <Head title="Salary calculation" />

            <PageHeader
                title="Salary calculation"
                description={
                    activeCountry === 'si'
                        ? `A Slovenian employee's payslip and what it costs the employer, with ${slovenia.parameters.year} rates.`
                        : `A UK sole trader's Self Assessment bill for the ${unitedKingdom.parameters.tax_year} tax year, from monthly income.`
                }
                actions={
                    <div className="max-tablet:hidden">{countrySwitch}</div>
                }
            />
            <div className="-mt-2 mb-5 tablet:hidden">{countrySwitch}</div>

            <div className="grid gap-5 desk:grid-cols-[minmax(0,26rem)_minmax(0,1fr)] desk:gap-6">
                <div className="desk:col-start-2 desk:row-start-1">{hero}</div>
                <Panel
                    title="Your details"
                    className="desk:sticky desk:top-6 desk:col-start-1 desk:row-span-2 desk:row-start-1 desk:self-start"
                >
                    {activeCountry === 'si' ? (
                        <SloveniaForm
                            draft={sloveniaDraft}
                            set={setSlovenia}
                            parameters={slovenia.parameters}
                            errors={errors}
                        />
                    ) : (
                        <UnitedKingdomForm
                            draft={unitedKingdomDraft}
                            set={setUnitedKingdom}
                            parameters={unitedKingdom.parameters}
                            errors={errors}
                        />
                    )}
                </Panel>
                <div className="space-y-5 desk:col-start-2 desk:space-y-6">
                    {details}
                </div>
            </div>
        </AppLayout>
    );
}
