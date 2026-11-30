import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import type { CategoryOptionLite } from '@/components/add-transaction-sheet';
import { CategoryOptionList } from '@/components/category-picker';
import type { PickerCategory, PickerGroup } from '@/components/category-picker';
import type { TagColorOption, TagOption } from '@/components/tag-chip';
import { TransactionTagPicker } from '@/components/transaction-tag-picker';
import { SideSummary, useTransferActions } from '@/components/transfer-link';
import type {
    TransferAccountOption,
    TransferFields,
} from '@/components/transfer-link';
import { Button } from '@/components/ui/button';

export type EditableTransaction = {
    id: number;
    account_id: number;
    name: string | null;
    merchant_name: string | null;
    /** The account it's on and its bank, shown at the top of the editor. */
    account?: string | null;
    institution?: string | null;
    category_id: number | null;
    category_type: 'expense' | 'income' | 'transfer';
    amount: number;
    tag_ids: number[];
} & TransferFields;

const fieldClasses =
    'h-11 w-full rounded-lg border border-control/70 bg-card px-3.5 text-[15px] text-foreground placeholder:text-muted-foreground';

function sameIds(left: number[], right: number[]): boolean {
    return (
        left.length === right.length && left.every((id) => right.includes(id))
    );
}

/** The editor's category list: income first for money in, with spending as money back. */
function CategoryList({
    options,
    selectedId,
    onSelect,
    incoming = false,
}: {
    options: {
        expense: CategoryOptionLite[];
        income: CategoryOptionLite[];
        transfer?: CategoryOptionLite[];
    };
    selectedId: number | null;
    onSelect: (option: PickerCategory) => void;
    incoming?: boolean;
}) {
    const groups = useMemo<PickerGroup[]>(() => {
        const expense = {
            key: 'expense',
            label: incoming ? 'Money back · lowers spending' : 'Expense',
            options: options.expense,
        };
        const income = {
            key: 'income',
            label: 'Income',
            options: options.income,
        };

        const transfer = {
            key: 'transfer',
            label: 'Transfer · not income or spending',
            options: options.transfer ?? [],
        };

        return incoming
            ? [income, expense, transfer]
            : [expense, income, transfer];
    }, [options, incoming]);

    return (
        <CategoryOptionList
            groups={groups}
            selectedId={selectedId}
            onSelect={(option) => (option ? onSelect(option) : undefined)}
            className="max-h-80 rounded-xl border border-border bg-card"
        />
    );
}

/**
 * Edit a transaction in place: category, how it's named, and its tags.
 * Changes save to the transaction's own account and come back to this page.
 */
export function TransactionEditor({
    transaction,
    categories,
    tags,
    colors,
    reload,
    onClose,
    from = 'activity',
    transferAccounts = [],
}: {
    transaction: EditableTransaction;
    categories: {
        expense: CategoryOptionLite[];
        income: CategoryOptionLite[];
        transfer?: CategoryOptionLite[];
    };
    tags: TagOption[];
    colors: TagColorOption[];
    reload: string[];
    onClose: () => void;
    from?: 'activity' | 'account';
    /** The user's accounts, for naming the other side of a transfer. */
    transferAccounts?: TransferAccountOption[];
}) {
    const [categoryId, setCategoryId] = useState<number | null>(
        transaction.category_id,
    );
    const [merchant, setMerchant] = useState(transaction.merchant_name ?? '');
    const [name, setName] = useState(transaction.name ?? '');
    const [tagIds, setTagIds] = useState<number[]>(transaction.tag_ids);
    const initialTransferAccount = transaction.transfer_account_id ?? null;
    const [transferAccountId, setTransferAccountId] = useState<number | null>(
        initialTransferAccount,
    );
    const [saving, setSaving] = useState(false);
    const transferActions = useTransferActions(reload);
    const isTransfer = useMemo(
        () =>
            categoryId !== null &&
            (categories.transfer ?? []).some(
                (option) => option.id === categoryId,
            ),
        [categories, categoryId],
    );
    const selectedCategory = useMemo(
        () =>
            [
                ...categories.expense,
                ...categories.income,
                ...(categories.transfer ?? []),
            ].find((option) => option.id === categoryId) ?? null,
        [categories, categoryId],
    );
    const otherAccounts = transferAccounts.filter(
        (account) => account.id !== transaction.account_id,
    );
    const incoming = transaction.amount > 0;
    const accountLabel = [transaction.institution, transaction.account]
        .filter(
            (part, index, parts): part is string =>
                !!part &&
                // "Revolut · Revolut": say it once.
                parts.findIndex(
                    (other) => other?.toLowerCase() === part.toLowerCase(),
                ) === index,
        )
        .join(' · ');
    const transferChanged =
        isTransfer && transferAccountId !== initialTransferAccount;
    const colorMap = useMemo(
        () => new Map(colors.map((color) => [color.value, color])),
        [colors],
    );

    const changed =
        categoryId !== transaction.category_id ||
        merchant.trim() !== (transaction.merchant_name ?? '') ||
        name.trim() !== (transaction.name ?? '') ||
        !sameIds(tagIds, transaction.tag_ids) ||
        transferChanged;

    const save = (): void => {
        const payload: Record<string, string | number | number[] | null> = {};

        if (categoryId !== transaction.category_id && categoryId !== null) {
            payload.category_id = categoryId;
        }

        if (merchant.trim() !== (transaction.merchant_name ?? '')) {
            payload.merchant_name = merchant.trim() || null;
        }

        if (name.trim() !== (transaction.name ?? '')) {
            payload.name = name.trim() || null;
        }

        if (!sameIds(tagIds, transaction.tag_ids)) {
            payload.tag_ids = tagIds;
        }

        if (transferChanged) {
            payload.transfer_account_id = transferAccountId;
        }

        router.patch(
            `/accounts/${transaction.account_id}/transactions/${transaction.id}?from=${from}`,
            payload,
            {
                preserveScroll: true,
                preserveState: true,
                only: reload,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: onClose,
            },
        );
    };

    return (
        <div className="grid gap-5 rounded-2xl border border-border bg-background p-4 tablet:p-5 desk:grid-cols-2">
            {accountLabel ? (
                <p className="flex min-w-0 items-baseline gap-2 text-[15px] desk:col-span-2">
                    <span className="shrink-0 text-muted-foreground">
                        {incoming ? 'Into' : 'From'}
                    </span>
                    <span className="truncate font-medium text-foreground">
                        {accountLabel}
                    </span>
                </p>
            ) : null}
            <div className="grid content-start gap-2">
                <span className="flex items-baseline justify-between gap-3 text-[15px] text-muted-foreground">
                    Category
                    {selectedCategory ? (
                        <span className="truncate text-foreground">
                            {selectedCategory.path.replaceAll(' / ', ' › ')}
                        </span>
                    ) : null}
                </span>
                <CategoryList
                    options={categories}
                    selectedId={categoryId}
                    onSelect={(option) => setCategoryId(option.id)}
                    incoming={transaction.amount > 0}
                />
                {isTransfer && otherAccounts.length > 0 ? (
                    <div className="mt-2 grid gap-2">
                        <label className="grid gap-2">
                            <span className="text-[15px] text-muted-foreground">
                                {incoming ? 'From account' : 'To account'}
                            </span>
                            <select
                                value={transferAccountId ?? ''}
                                onChange={(event) =>
                                    setTransferAccountId(
                                        event.target.value === ''
                                            ? null
                                            : Number(event.target.value),
                                    )
                                }
                                className={fieldClasses}
                                disabled={saving}
                            >
                                <option value="">Not chosen</option>
                                {otherAccounts.map((account) => (
                                    <option key={account.id} value={account.id}>
                                        {account.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {transaction.transfer_partner && !transferChanged ? (
                            <div className="flex items-center justify-between gap-3 rounded-lg border border-border bg-card px-3.5 py-2.5">
                                <span className="grid min-w-0 gap-0.5">
                                    <span className="text-sm text-muted-foreground">
                                        Linked with
                                    </span>
                                    <SideSummary
                                        side={transaction.transfer_partner}
                                    />
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    className="h-10 rounded-lg px-3 text-[15px]"
                                    disabled={transferActions.busy || saving}
                                    onClick={() =>
                                        transferActions.unlink(transaction.id)
                                    }
                                >
                                    Unlink
                                </Button>
                            </div>
                        ) : null}
                    </div>
                ) : null}
                {(transaction.transfer_suggestions ?? []).length > 0 &&
                !transaction.transfer_partner ? (
                    <div className="mt-2 grid gap-2 rounded-lg border border-border bg-card p-3.5">
                        <span className="text-[15px] text-foreground">
                            Is this a transfer between your accounts?
                        </span>
                        {(transaction.transfer_suggestions ?? []).map(
                            (suggestion) => (
                                <div
                                    key={suggestion.match_id}
                                    className="flex flex-wrap items-center justify-between gap-2"
                                >
                                    <SideSummary side={suggestion} />
                                    <span className="flex gap-1">
                                        <Button
                                            type="button"
                                            className="h-10 rounded-lg px-4 text-[15px]"
                                            disabled={
                                                transferActions.busy || saving
                                            }
                                            onClick={() =>
                                                transferActions.confirm(
                                                    suggestion.match_id,
                                                )
                                            }
                                        >
                                            Link
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            className="h-10 rounded-lg px-3 text-[15px]"
                                            disabled={
                                                transferActions.busy || saving
                                            }
                                            onClick={() =>
                                                transferActions.dismiss(
                                                    suggestion.match_id,
                                                )
                                            }
                                        >
                                            Not a transfer
                                        </Button>
                                    </span>
                                </div>
                            ),
                        )}
                    </div>
                ) : null}
            </div>
            <div className="grid content-start gap-4">
                <label className="grid gap-2">
                    <span className="text-[15px] text-muted-foreground">
                        Merchant
                    </span>
                    <input
                        value={merchant}
                        onChange={(event) => setMerchant(event.target.value)}
                        maxLength={255}
                        className={fieldClasses}
                    />
                </label>
                <label className="grid gap-2">
                    <span className="text-[15px] text-muted-foreground">
                        Description
                    </span>
                    <input
                        value={name}
                        onChange={(event) => setName(event.target.value)}
                        maxLength={255}
                        className={fieldClasses}
                    />
                </label>
                <TransactionTagPicker
                    tags={tags}
                    selectedIds={tagIds}
                    onToggle={(tagId) =>
                        setTagIds((current) =>
                            current.includes(tagId)
                                ? current.filter((id) => id !== tagId)
                                : [...current, tagId],
                        )
                    }
                    onCreated={(tag) =>
                        setTagIds((current) =>
                            current.includes(tag.id)
                                ? current
                                : [...current, tag.id],
                        )
                    }
                    colors={colors}
                    colorMap={colorMap}
                    disabled={saving}
                />
                <div className="mt-1 flex justify-end gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        className="h-11 rounded-lg px-4 text-[15px]"
                        onClick={onClose}
                        disabled={saving}
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        className="h-11 rounded-lg px-5 text-[15px]"
                        onClick={save}
                        disabled={!changed || saving}
                    >
                        {saving ? 'Saving…' : 'Save changes'}
                    </Button>
                </div>
            </div>
        </div>
    );
}
