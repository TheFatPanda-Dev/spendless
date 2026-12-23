import { Head, Link, router } from '@inertiajs/react';
import History from 'lucide-react/dist/esm/icons/history.js';
import RefreshCw from 'lucide-react/dist/esm/icons/refresh-cw.js';
import Trash2 from 'lucide-react/dist/esm/icons/trash-2.js';
import { useMemo, useState } from 'react';
import AddNewWalletMenu from '@/components/add-new-wallet-menu';
import BankLogo from '@/components/bank-logo';
import Heading from '@/components/heading';
import { useDateFormat } from '@/components/kit';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useBankAccountLinkedRefresh } from '@/hooks/use-bank-account-linked-refresh';
import { useSyncAllConnections } from '@/hooks/use-sync-all-connections';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { openBankPopup } from '@/lib/bank-popup';
import { formatDate, formatMomentDate } from '@/lib/dates';
import type { DateFormat } from '@/lib/dates';
import type { BankConnectionStatus, BreadcrumbItem } from '@/types';

type Account = {
    id: number;
    display_name: string | null;
    name: string | null;
    official_name: string | null;
    institution_name: string | null;
    wallet_name: string | null;
    wallet_id: number | null;
    institution_logo?: string | null;
    mask: string | null;
    currency: string | null;
    is_active: boolean;
    connection: BankConnectionStatus | null;
};

type Props = {
    accounts: Account[];
    base_currency: {
        selected: string;
        options: Array<{
            code: string;
            label: string;
        }>;
    };
    number_locale: {
        selected: string;
        options: Array<{
            code: string;
            label: string;
            example: string;
        }>;
    };
    date_format_options: DateFormat[];
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Wallet settings',
        href: '/settings/wallets',
    },
];

function accountTitle(account: Account): string {
    return (
        account.display_name ??
        account.name ??
        account.official_name ??
        'Linked Account'
    );
}

export default function WalletSettings({
    accounts,
    base_currency,
    number_locale,
    date_format_options,
}: Props) {
    const [values, setValues] = useState<Record<number, string>>(() =>
        accounts.reduce<Record<number, string>>((carry, account) => {
            carry[account.id] = account.display_name ?? '';

            return carry;
        }, {}),
    );
    const [savingId, setSavingId] = useState<number | null>(null);
    const [deletingId, setDeletingId] = useState<number | null>(null);
    const [baseCurrency, setBaseCurrency] = useState<string>(
        base_currency.selected,
    );
    const [isSavingBaseCurrency, setIsSavingBaseCurrency] = useState(false);
    const [showBaseCurrencySaved, setShowBaseCurrencySaved] = useState(false);
    const [numberLocale, setNumberLocale] = useState<string>(
        number_locale.selected,
    );
    const [isSavingNumberLocale, setIsSavingNumberLocale] = useState(false);
    const [showNumberLocaleSaved, setShowNumberLocaleSaved] = useState(false);

    const dateFormat = useDateFormat();
    const [dateFormatChoice, setDateFormatChoice] =
        useState<DateFormat>(dateFormat);
    const [isSavingDateFormat, setIsSavingDateFormat] = useState(false);
    const [showDateFormatSaved, setShowDateFormatSaved] = useState(false);

    useBankAccountLinkedRefresh({ only: ['accounts'] });

    const {
        isSyncing,
        successMessage: syncSuccessMessage,
        errorMessage: syncErrorMessage,
        startSyncAll,
        clearSuccessMessage,
        clearErrorMessage,
    } = useSyncAllConnections({ only: ['accounts'] });

    const hasAccounts = useMemo(() => accounts.length > 0, [accounts.length]);

    const handleSave = (accountId: number): void => {
        if (savingId !== null) {
            return;
        }

        setSavingId(accountId);

        router.patch(
            `/settings/wallets/accounts/${accountId}`,
            {
                display_name: values[accountId] ?? '',
            },
            {
                preserveScroll: true,
                onFinish: () => setSavingId(null),
            },
        );
    };

    const handleDelete = (accountId: number, label: string): void => {
        if (deletingId !== null) {
            return;
        }

        const confirmed = window.confirm(
            `Delete ${label} and all of its transactions permanently?`,
        );

        if (!confirmed) {
            return;
        }

        setDeletingId(accountId);

        router.delete(`/settings/wallets/accounts/${accountId}`, {
            preserveScroll: true,
            onFinish: () => setDeletingId(null),
        });
    };

    const handleAddNewWallet = (): void => {
        if (!openBankPopup()) {
            window.alert(
                'Popup was blocked. Please allow popups and try again.',
            );
        }
    };

    const handleBaseCurrencyChange = (nextBaseCurrency: string): void => {
        if (isSavingBaseCurrency) {
            return;
        }

        setBaseCurrency(nextBaseCurrency);
        setIsSavingBaseCurrency(true);

        router.patch(
            '/settings/wallets/base-currency',
            { base_currency: nextBaseCurrency },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowBaseCurrencySaved(true);
                    window.setTimeout(() => {
                        setShowBaseCurrencySaved(false);
                    }, 2500);
                },
                onError: () => {
                    setBaseCurrency(base_currency.selected);
                    setShowBaseCurrencySaved(false);
                },
                onFinish: () => {
                    setIsSavingBaseCurrency(false);
                },
            },
        );
    };

    const handleNumberLocaleChange = (nextNumberLocale: string): void => {
        if (isSavingNumberLocale) {
            return;
        }

        setNumberLocale(nextNumberLocale);
        setIsSavingNumberLocale(true);

        router.patch(
            '/settings/wallets/number-locale',
            { number_locale: nextNumberLocale },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowNumberLocaleSaved(true);
                    window.setTimeout(() => {
                        setShowNumberLocaleSaved(false);
                    }, 2500);
                },
                onError: () => {
                    setNumberLocale(number_locale.selected);
                    setShowNumberLocaleSaved(false);
                },
                onFinish: () => {
                    setIsSavingNumberLocale(false);
                },
            },
        );
    };

    const handleDateFormatChange = (nextDateFormat: DateFormat): void => {
        if (isSavingDateFormat) {
            return;
        }

        setDateFormatChoice(nextDateFormat);
        setIsSavingDateFormat(true);

        router.patch(
            '/settings/wallets/date-format',
            { date_format: nextDateFormat },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowDateFormatSaved(true);
                    window.setTimeout(() => {
                        setShowDateFormatSaved(false);
                    }, 2500);
                },
                onError: () => {
                    setDateFormatChoice(dateFormat);
                    setShowDateFormatSaved(false);
                },
                onFinish: () => {
                    setIsSavingDateFormat(false);
                },
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Wallet settings" />

            <SettingsLayout>
                <div className="space-y-6">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <Heading
                            variant="small"
                            title="Bank accounts"
                            description="Set custom names for dashboard cards or delete linked accounts completely."
                        />

                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                className="h-11 rounded-lg border-control/70 px-3.5 text-[15px]"
                                onClick={() => {
                                    void startSyncAll();
                                }}
                                disabled={isSyncing}
                            >
                                <RefreshCw
                                    className={`size-4 ${isSyncing ? 'animate-spin' : ''}`}
                                    strokeWidth={1.75}
                                />
                                Sync all
                            </Button>

                            <AddNewWalletMenu
                                onConnectBank={handleAddNewWallet}
                            />
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                        <div className="rounded-lg border border-border bg-card/70 p-4">
                            <p className="text-sm font-semibold text-foreground">
                                Dashboard base currency
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Dashboard totals and account amounts will use
                                this currency as the converted display value.
                            </p>

                            <div className="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                                <div className="relative min-w-0">
                                    <select
                                        value={baseCurrency}
                                        onChange={(event) =>
                                            handleBaseCurrencyChange(
                                                event.target.value,
                                            )
                                        }
                                        disabled={isSavingBaseCurrency}
                                        className="h-10 w-full appearance-none rounded-md border border-input bg-background pr-9 pl-3 text-sm"
                                    >
                                        {base_currency.options.map(
                                            (currencyOption) => (
                                                <option
                                                    key={currencyOption.code}
                                                    value={currencyOption.code}
                                                >
                                                    {currencyOption.label}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                </div>

                                <span className="text-xs text-muted-foreground">
                                    {isSavingBaseCurrency
                                        ? 'Saving base currency...'
                                        : showBaseCurrencySaved
                                          ? 'Base currency saved'
                                          : 'Saved automatically'}
                                </span>
                            </div>
                        </div>

                        <div className="rounded-lg border border-border bg-card/70 p-4">
                            <p className="text-sm font-semibold text-foreground">
                                Number localization
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Choose your preferred number format style for
                                dashboard amounts.
                            </p>

                            <div className="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                                <div className="relative min-w-0">
                                    <select
                                        value={numberLocale}
                                        onChange={(event) =>
                                            handleNumberLocaleChange(
                                                event.target.value,
                                            )
                                        }
                                        disabled={isSavingNumberLocale}
                                        className="h-10 w-full appearance-none rounded-md border border-input bg-background pr-9 pl-3 text-sm"
                                    >
                                        {number_locale.options.map(
                                            (localeOption) => (
                                                <option
                                                    key={localeOption.code}
                                                    value={localeOption.code}
                                                >
                                                    {localeOption.label} (
                                                    {localeOption.example})
                                                </option>
                                            ),
                                        )}
                                    </select>
                                </div>

                                <span className="text-xs text-muted-foreground">
                                    {isSavingNumberLocale
                                        ? 'Saving number localization...'
                                        : showNumberLocaleSaved
                                          ? 'Number localization saved'
                                          : 'Saved automatically'}
                                </span>
                            </div>
                        </div>

                        <div className="rounded-lg border border-border bg-card/70 p-4">
                            <label
                                htmlFor="date-format"
                                className="text-sm font-semibold text-foreground"
                            >
                                Date format
                            </label>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Every date in SpendLess and its emails is
                                written this way.
                            </p>

                            <div className="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                                <div className="relative shrink-0">
                                    <select
                                        id="date-format"
                                        value={dateFormatChoice}
                                        onChange={(event) =>
                                            handleDateFormatChange(
                                                event.target
                                                    .value as DateFormat,
                                            )
                                        }
                                        disabled={isSavingDateFormat}
                                        className="h-10 w-full appearance-none rounded-md border border-input bg-background pr-9 pl-3 text-sm"
                                    >
                                        {date_format_options.map((option) => (
                                            <option key={option} value={option}>
                                                {option} (
                                                {formatMomentDate(
                                                    new Date(),
                                                    option,
                                                )}
                                                )
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <span className="text-xs text-muted-foreground">
                                    {isSavingDateFormat
                                        ? 'Saving date format...'
                                        : showDateFormatSaved
                                          ? 'Date format saved'
                                          : 'Saved automatically'}
                                </span>
                            </div>
                        </div>
                    </div>

                    {!hasAccounts ? (
                        <div className="rounded-lg border border-dashed border-border p-4 text-sm text-muted-foreground">
                            No linked bank accounts yet.
                        </div>
                    ) : (
                        <div className="space-y-3">
                            {syncErrorMessage ? (
                                <div className="flex items-center justify-between gap-2 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive">
                                    <span>{syncErrorMessage}</span>
                                    <button
                                        type="button"
                                        className="text-xs font-semibold"
                                        onClick={clearErrorMessage}
                                    >
                                        Dismiss
                                    </button>
                                </div>
                            ) : null}

                            {syncSuccessMessage ? (
                                <div className="flex items-center justify-between gap-2 rounded-lg border border-transparent bg-hero px-3 py-2 text-sm text-positive">
                                    <span>{syncSuccessMessage}</span>
                                    <button
                                        type="button"
                                        className="text-xs font-semibold"
                                        onClick={clearSuccessMessage}
                                    >
                                        Dismiss
                                    </button>
                                </div>
                            ) : null}

                            {accounts.map((account) => {
                                const title = accountTitle(account);
                                const isSaving = savingId === account.id;
                                const isDeleting = deletingId === account.id;

                                return (
                                    <div
                                        key={account.id}
                                        className="space-y-3 rounded-lg border border-border bg-card/70 p-4"
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex min-w-0 items-center gap-3">
                                                <BankLogo
                                                    src={
                                                        account.institution_logo
                                                    }
                                                    name={
                                                        account.institution_name ??
                                                        title
                                                    }
                                                    provider={
                                                        account.connection
                                                            ?.provider
                                                    }
                                                    className="size-10 rounded-xl"
                                                />
                                                <div className="min-w-0">
                                                    <p className="text-sm font-semibold text-foreground">
                                                        {title}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {account.institution_name ??
                                                            'Institution'}
                                                        {account.mask
                                                            ? ` • **** ${account.mask}`
                                                            : ''}
                                                        {account.wallet_name
                                                            ? ` • Wallet: ${account.wallet_name}`
                                                            : ''}
                                                        {account.connection
                                                            ?.provider ===
                                                            'enable_banking' &&
                                                        account.connection
                                                            .consent_valid_until
                                                            ? ` • Access until ${formatDate(account.connection.consent_valid_until.slice(0, 10), dateFormat)}`
                                                            : ''}
                                                    </p>
                                                    {account.connection
                                                        ?.status ===
                                                    'needs_reauth' ? (
                                                        <p className="mt-1 text-xs font-medium text-warning">
                                                            Not syncing:
                                                            reconnect this bank
                                                            from the Overview.
                                                        </p>
                                                    ) : !account.is_active ? (
                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                            No longer shared by
                                                            the bank. History is
                                                            kept.
                                                        </p>
                                                    ) : null}
                                                </div>
                                            </div>
                                            {account.wallet_id !== null ? (
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    size="sm"
                                                    className="rounded-lg"
                                                >
                                                    <Link
                                                        href={`/wallets/${account.wallet_id}`}
                                                        prefetch
                                                    >
                                                        <History
                                                            className="size-4"
                                                            strokeWidth={1.75}
                                                        />
                                                        Settings & history
                                                    </Link>
                                                </Button>
                                            ) : null}
                                        </div>

                                        <div className="grid gap-2 sm:grid-cols-[1fr_auto_auto] sm:items-center">
                                            <Input
                                                value={values[account.id] ?? ''}
                                                onChange={(event) =>
                                                    setValues((current) => ({
                                                        ...current,
                                                        [account.id]:
                                                            event.target.value,
                                                    }))
                                                }
                                                placeholder={
                                                    account.name ??
                                                    account.official_name ??
                                                    'Enter custom name'
                                                }
                                                maxLength={120}
                                            />

                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={
                                                    isSaving || isDeleting
                                                }
                                                onClick={() =>
                                                    handleSave(account.id)
                                                }
                                            >
                                                {isSaving
                                                    ? 'Saving...'
                                                    : 'Save name'}
                                            </Button>

                                            <Button
                                                type="button"
                                                variant="destructive"
                                                disabled={
                                                    isSaving || isDeleting
                                                }
                                                onClick={() =>
                                                    handleDelete(
                                                        account.id,
                                                        title,
                                                    )
                                                }
                                            >
                                                <Trash2 className="size-4" />
                                                {isDeleting
                                                    ? 'Deleting...'
                                                    : 'Delete'}
                                            </Button>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
