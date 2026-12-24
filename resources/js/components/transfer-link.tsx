import { router } from '@inertiajs/react';
import ArrowLeftRight from 'lucide-react/dist/esm/icons/arrow-left-right.js';
import { useState } from 'react';
import { useDateFormat, useLocale } from '@/components/kit';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/dates';
import { formatMoney } from '@/lib/money';

/** One side of a transfer between the user's own accounts. */
export type TransferSide = {
    id: number;
    account_id: number;
    account: string | null;
    name: string | null;
    amount: number;
    currency: string;
    date: string | null;
};

export type TransferSuggestion = TransferSide & { match_id: number };

export type TransferPair = {
    id: number;
    outgoing: TransferSide;
    incoming: TransferSide;
};

export type TransferAccountOption = {
    id: number;
    name: string;
    logo?: string | null;
    provider?: string | null;
};

/** The transfer fields every presented transaction carries. */
export type TransferFields = {
    transfer_account_id?: number | null;
    transfer_account?: string | null;
    transfer_partner?: TransferSide | null;
    transfer_suggestions?: TransferSuggestion[];
};

/** "to Nationwide" for money out, "from Barclays" for money in. */
export function transferLabel(
    amount: number,
    account: string | null | undefined,
): string | null {
    if (!account) {
        return null;
    }

    return `${amount < 0 ? 'to' : 'from'} ${account}`;
}

export function useTransferActions(reload: string[]) {
    const [busy, setBusy] = useState(false);
    const options = {
        preserveScroll: true,
        preserveState: true,
        only: reload,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };

    return {
        busy,
        confirm: (matchId: number) =>
            router.post(`/transfers/${matchId}/confirm`, {}, options),
        dismiss: (matchId: number) =>
            router.post(`/transfers/${matchId}/dismiss`, {}, options),
        unlink: (transactionId: number) =>
            router.delete(`/transactions/${transactionId}/transfer`, options),
    };
}

/** "Nationwide · +500,00 £ · 12/23/2026" */
export function SideSummary({ side }: { side: TransferSide }) {
    const locale = useLocale();
    const dateFormat = useDateFormat();

    return (
        <span className="min-w-0">
            <span className="block truncate text-[15px] text-foreground">
                {side.account ?? 'Account'}
                {side.name ? (
                    <span className="text-muted-foreground">
                        {' · '}
                        {side.name}
                    </span>
                ) : null}
            </span>
            <span className="block text-sm text-muted-foreground">
                <span className="amount">
                    {formatMoney(side.amount, side.currency, locale, 'always')}
                </span>
                {side.date ? ` · ${formatDate(side.date, dateFormat)}` : ''}
            </span>
        </span>
    );
}

/**
 * Pairs that may be one transfer between the user's own accounts, waiting for an
 * answer. Shown at the top of Activity.
 */
export function TransfersToConfirm({
    pairs,
    reload,
}: {
    pairs: TransferPair[];
    reload: string[];
}) {
    const { busy, confirm, dismiss } = useTransferActions(reload);

    if (pairs.length === 0) {
        return null;
    }

    return (
        <section
            aria-label="Transfers to confirm"
            className="mb-6 rounded-card border border-border bg-card p-4 tablet:p-5"
        >
            <h2 className="text-sm font-medium tracking-[0.1em] text-muted-foreground uppercase">
                Transfers to confirm · {pairs.length}
            </h2>
            <p className="mt-1 text-[15px] text-muted-foreground">
                These look like money moved between your own accounts. Link them
                to count them as a transfer, not income or spending.
            </p>
            <ul className="mt-3 divide-y divide-border">
                {pairs.map((pair) => (
                    <li
                        key={pair.id}
                        className="grid gap-3 py-3 tablet:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)_auto] tablet:items-center"
                    >
                        <SideSummary side={pair.outgoing} />
                        <ArrowLeftRight
                            className="hidden size-4 text-muted-foreground tablet:block"
                            strokeWidth={1.75}
                            aria-hidden
                        />
                        <SideSummary side={pair.incoming} />
                        <span className="flex gap-2">
                            <Button
                                type="button"
                                className="h-10 rounded-lg px-4 text-[15px]"
                                disabled={busy}
                                onClick={() => confirm(pair.id)}
                            >
                                Link
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                className="h-10 rounded-lg px-3 text-[15px]"
                                disabled={busy}
                                onClick={() => dismiss(pair.id)}
                            >
                                Not a transfer
                            </Button>
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}
