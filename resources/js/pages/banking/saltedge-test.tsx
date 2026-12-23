import { Head, Link, router, useForm } from '@inertiajs/react';
import Copy from 'lucide-react/dist/esm/icons/copy.js';
import type { FormEvent } from 'react';
import { PageHeader, Panel, useDateFormat, useLocale } from '@/components/kit';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime } from '@/lib/dates';
import { formatMoney } from '@/lib/money';

type Raw = Record<string, unknown>;

type Connection = {
    id: string;
    provider_code: string | null;
    provider_name: string | null;
    country_code: string | null;
    status: string | null;
    last_stage: string | null;
    created_at: string | null;
    raw: Raw;
};

type Transaction = {
    id: string;
    made_on: string | null;
    amount: number | null;
    currency_code: string | null;
    description: string | null;
    category: string | null;
    status: string | null;
    raw: Raw;
};

type Account = {
    id: string;
    name: string | null;
    nature: string | null;
    balance: number | null;
    currency_code: string | null;
    iban: string | null;
    transactions: Transaction[];
    raw: Raw;
};

type Callback = {
    id: number;
    type: string;
    connection_id: string | null;
    signature_status: string;
    payload: Raw;
    received_at: string | null;
};

type Props = {
    configured: boolean;
    signing: boolean;
    verifiesCallbacks: boolean;
    customer: {
        customer_id: string;
        identifier: string;
        created_at: string;
    } | null;
    connections: Connection[];
    selected: { id: string; accounts: Account[] } | null;
    error: string | null;
    fakeProviders: string[];
    returnUrl: string;
    callbackUrls: Array<{ type: string; url: string }>;
    callbacks: Callback[];
};

const PAGE = '/saltedge-test';

const selectClasses =
    'h-10 rounded-md border border-input bg-background px-3 text-sm text-foreground';

function RawJson({
    value,
    label = 'Raw JSON',
}: {
    value: unknown;
    label?: string;
}) {
    return (
        <details className="mt-2 text-xs">
            <summary className="cursor-pointer text-muted-foreground">
                {label}
            </summary>
            <pre className="mt-2 max-h-80 overflow-auto rounded-md bg-muted p-3 text-[12px] leading-relaxed text-foreground">
                {JSON.stringify(value, null, 2)}
            </pre>
        </details>
    );
}

function CopyRow({ label, url }: { label: string; url: string }) {
    return (
        <div className="flex min-w-0 items-center gap-3 py-2">
            <span className="w-32 shrink-0 text-sm text-muted-foreground">
                {label}
            </span>
            <code className="min-w-0 flex-1 truncate text-sm text-foreground">
                {url}
            </code>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label={`Copy ${label} URL`}
                onClick={() => void navigator.clipboard?.writeText(url)}
            >
                <Copy className="size-4" />
            </Button>
        </div>
    );
}

function money(amount: number | null, currency: string | null, locale: string) {
    return amount === null
        ? '—'
        : formatMoney(amount, currency ?? 'EUR', locale);
}

export default function SaltEdgeTest({
    configured,
    signing,
    verifiesCallbacks,
    customer,
    connections,
    selected,
    error,
    fakeProviders,
    returnUrl,
    callbackUrls,
    callbacks,
}: Props) {
    const locale = useLocale();
    const dateFormat = useDateFormat();
    const connectForm = useForm({ provider_code: fakeProviders[0] ?? '' });

    const connect = (event: FormEvent) => {
        event.preventDefault();
        connectForm.post(`${PAGE}/connect`);
    };

    const removeConnection = (id: string) => {
        if (window.confirm(`Remove Salt Edge connection ${id}?`)) {
            router.delete(`${PAGE}/connections/${id}`, {
                preserveScroll: true,
            });
        }
    };

    const resetCustomer = () => {
        if (
            window.confirm(
                'Delete this Salt Edge customer and all of its connections?',
            )
        ) {
            router.delete(`${PAGE}/customer`);
        }
    };

    return (
        <AppLayout>
            <Head title="Salt Edge test" />

            <PageHeader
                title="Salt Edge test"
                description="Try Salt Edge with its fake banks. Accounts and transactions are read from Salt Edge and shown here only; nothing is added to your wallets."
            />

            <div className="space-y-5 desk:space-y-6">
                {!configured ? (
                    <Panel title="Not set up">
                        <p className="text-sm text-muted-foreground">
                            Add <code>SALTEDGE_APP_ID</code> and{' '}
                            <code>SALTEDGE_SECRET</code> to <code>.env</code>{' '}
                            and clear the config cache.
                        </p>
                    </Panel>
                ) : null}

                {error ? (
                    <div className="rounded-card border border-destructive/40 bg-destructive/5 p-4 text-sm text-destructive">
                        {error}
                    </div>
                ) : null}

                {configured ? (
                    <Panel
                        title="Customer"
                        action={
                            customer ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={resetCustomer}
                                >
                                    Delete customer
                                </Button>
                            ) : null
                        }
                    >
                        {customer ? (
                            <dl className="grid gap-2 text-sm tablet:grid-cols-[10rem_1fr]">
                                <dt className="text-muted-foreground">
                                    Customer id
                                </dt>
                                <dd className="font-mono">
                                    {customer.customer_id}
                                </dd>
                                <dt className="text-muted-foreground">
                                    Identifier
                                </dt>
                                <dd className="font-mono break-all">
                                    {customer.identifier}
                                </dd>
                                <dt className="text-muted-foreground">
                                    Request signing
                                </dt>
                                <dd>
                                    {signing ? 'On' : 'Off (fine until Live)'}
                                </dd>
                            </dl>
                        ) : (
                            <div className="flex flex-wrap items-center gap-3">
                                <p className="text-sm text-muted-foreground">
                                    Salt Edge needs a customer before it can
                                    connect a bank.
                                </p>
                                <Button
                                    type="button"
                                    onClick={() =>
                                        router.post(`${PAGE}/customer`)
                                    }
                                >
                                    Create customer
                                </Button>
                            </div>
                        )}
                    </Panel>
                ) : null}

                {configured && customer ? (
                    <Panel title="Connect a fake bank">
                        <form
                            onSubmit={connect}
                            className="flex flex-wrap items-center gap-3"
                        >
                            <select
                                className={selectClasses}
                                value={connectForm.data.provider_code}
                                onChange={(event) =>
                                    connectForm.setData(
                                        'provider_code',
                                        event.target.value,
                                    )
                                }
                                aria-label="Provider"
                            >
                                {fakeProviders.map((code) => (
                                    <option key={code} value={code}>
                                        {code}
                                    </option>
                                ))}
                                <option value="">
                                    Let me pick in Salt Edge
                                </option>
                            </select>
                            <Button
                                type="submit"
                                disabled={connectForm.processing}
                            >
                                Open Salt Edge Connect
                            </Button>
                        </form>
                        <p className="mt-3 text-xs text-muted-foreground">
                            A Pending client can only use fake providers, and at
                            most 10 fake connections. Remove old ones below to
                            free a slot. Each fake bank's login screen shows the
                            test credentials to use.
                        </p>
                    </Panel>
                ) : null}

                {customer ? (
                    <Panel title={`Connections (${connections.length})`}>
                        {connections.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No connections yet.
                            </p>
                        ) : (
                            <ul className="divide-y divide-border">
                                {connections.map((connection) => (
                                    <li
                                        key={connection.id}
                                        className="flex flex-wrap items-center gap-3 py-3"
                                    >
                                        <div className="min-w-0 flex-1">
                                            <p className="font-medium text-foreground">
                                                {connection.provider_name ??
                                                    connection.provider_code}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                #{connection.id} ·{' '}
                                                {connection.status ?? 'unknown'}
                                                {connection.last_stage
                                                    ? ` · ${connection.last_stage}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <Button
                                            asChild
                                            variant={
                                                selected?.id === connection.id
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            size="sm"
                                        >
                                            <Link
                                                href={`${PAGE}?connection=${connection.id}`}
                                                preserveScroll
                                            >
                                                Show data
                                            </Link>
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                removeConnection(connection.id)
                                            }
                                        >
                                            Remove
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                ) : null}

                {selected ? (
                    <Panel title={`Connection #${selected.id}`}>
                        {selected.accounts.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No accounts yet. Salt Edge may still be
                                fetching; reload in a few seconds.
                            </p>
                        ) : null}
                        <div className="space-y-6">
                            {selected.accounts.map((account) => (
                                <div key={account.id}>
                                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                                        <h3 className="font-medium text-foreground">
                                            {account.name ?? account.id}
                                            <span className="ml-2 text-xs font-normal text-muted-foreground">
                                                {account.nature}
                                                {account.iban
                                                    ? ` · ${account.iban}`
                                                    : ''}
                                            </span>
                                        </h3>
                                        <span className="font-mono text-sm tabular-nums">
                                            {money(
                                                account.balance,
                                                account.currency_code,
                                                locale,
                                            )}
                                        </span>
                                    </div>
                                    <div className="mt-3 overflow-x-auto">
                                        <table className="w-full min-w-[32rem] text-sm">
                                            <thead>
                                                <tr className="text-left text-xs text-muted-foreground">
                                                    <th className="py-2 pr-3 font-normal">
                                                        Date
                                                    </th>
                                                    <th className="py-2 pr-3 font-normal">
                                                        Description
                                                    </th>
                                                    <th className="py-2 pr-3 font-normal">
                                                        Category
                                                    </th>
                                                    <th className="py-2 text-right font-normal">
                                                        Amount
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-border">
                                                {account.transactions.map(
                                                    (transaction) => (
                                                        <tr
                                                            key={transaction.id}
                                                        >
                                                            <td className="py-2 pr-3 whitespace-nowrap">
                                                                {transaction.made_on
                                                                    ? formatDate(
                                                                          transaction.made_on,
                                                                          dateFormat,
                                                                      )
                                                                    : ''}
                                                            </td>
                                                            <td className="py-2 pr-3">
                                                                {
                                                                    transaction.description
                                                                }
                                                            </td>
                                                            <td className="py-2 pr-3 text-muted-foreground">
                                                                {
                                                                    transaction.category
                                                                }
                                                            </td>
                                                            <td className="py-2 text-right font-mono whitespace-nowrap tabular-nums">
                                                                {money(
                                                                    transaction.amount,
                                                                    transaction.currency_code,
                                                                    locale,
                                                                )}
                                                            </td>
                                                        </tr>
                                                    ),
                                                )}
                                            </tbody>
                                        </table>
                                        {account.transactions.length === 0 ? (
                                            <p className="py-2 text-sm text-muted-foreground">
                                                No transactions.
                                            </p>
                                        ) : null}
                                    </div>
                                    <RawJson
                                        value={account.raw}
                                        label="Account JSON"
                                    />
                                    {account.transactions[0] ? (
                                        <RawJson
                                            value={account.transactions[0].raw}
                                            label="First transaction JSON"
                                        />
                                    ) : null}
                                </div>
                            ))}
                        </div>
                    </Panel>
                ) : null}

                <Panel title="Callbacks">
                    <p className="text-sm text-muted-foreground">
                        Enter these in the Salt Edge dashboard. Signature checks
                        are{' '}
                        {verifiesCallbacks
                            ? 'on.'
                            : 'off (set SALTEDGE_CALLBACK_PUBLIC_KEY_PATH to turn them on).'}
                    </p>
                    <div className="mt-3 divide-y divide-border">
                        <CopyRow label="Return URL" url={returnUrl} />
                        {callbackUrls.map((callback) => (
                            <CopyRow
                                key={callback.type}
                                label={callback.type}
                                url={callback.url}
                            />
                        ))}
                    </div>

                    <h3 className="mt-6 text-sm font-medium text-foreground">
                        Received ({callbacks.length})
                    </h3>
                    {callbacks.length === 0 ? (
                        <p className="mt-2 text-sm text-muted-foreground">
                            None yet.
                        </p>
                    ) : (
                        <ul className="mt-2 divide-y divide-border">
                            {callbacks.map((callback) => (
                                <li key={callback.id} className="py-2">
                                    <p className="text-sm">
                                        <span className="font-medium">
                                            {callback.type}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {callback.connection_id
                                                ? ` · connection #${callback.connection_id}`
                                                : ''}
                                            {` · ${callback.signature_status}`}
                                            {callback.received_at
                                                ? ` · ${formatDateTime(callback.received_at, dateFormat)}`
                                                : ''}
                                        </span>
                                    </p>
                                    <RawJson value={callback.payload} />
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>
        </AppLayout>
    );
}
