import { Head, useForm } from '@inertiajs/react';
import CircleAlert from 'lucide-react/dist/esm/icons/circle-alert.js';
import Pencil from 'lucide-react/dist/esm/icons/pencil.js';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { IconTile, PageHeader, Panel, useLocale } from '@/components/kit';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDay, formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

type Subscription = {
    id: number;
    name: string;
    detail: string | null;
    icon: string;
    color?: string | null;
    category: string;
    amount: number;
    currency: string;
    paid_on: string;
    starts_on: string;
    ends_on: string | null;
    ongoing: boolean;
    ended: boolean;
};

type Props = {
    subscriptions: Subscription[];
    categoryName: string;
};

const fieldClasses =
    'h-12 w-full rounded-lg border border-control/70 bg-card px-4 text-base text-foreground';

function DatesForm({
    subscription,
    onDone,
}: {
    subscription: Subscription;
    onDone: () => void;
}) {
    const form = useForm({
        starts_on: subscription.starts_on,
        ends_on: subscription.ends_on ?? '',
        ongoing: subscription.ongoing,
    });
    const id = `subscription-${subscription.id}`;

    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            ends_on: data.ongoing || data.ends_on === '' ? null : data.ends_on,
        }));
        form.put(`/subscriptions/${subscription.id}`, {
            preserveScroll: true,
            onSuccess: () => onDone(),
        });
    };

    return (
        <form
            onSubmit={submit}
            className="mt-4 grid gap-3 tablet:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto_auto_auto] tablet:items-end"
        >
            <div>
                <label
                    htmlFor={`${id}-start`}
                    className="mb-1.5 block text-sm text-muted-foreground"
                >
                    Started
                </label>
                <input
                    id={`${id}-start`}
                    type="date"
                    required
                    value={form.data.starts_on}
                    onChange={(event) =>
                        form.setData('starts_on', event.target.value)
                    }
                    className={fieldClasses}
                />
                <InputError message={form.errors.starts_on} className="mt-2" />
            </div>
            <div>
                <label
                    htmlFor={`${id}-end`}
                    className="mb-1.5 block text-sm text-muted-foreground"
                >
                    Ends
                </label>
                <input
                    id={`${id}-end`}
                    type="date"
                    min={form.data.starts_on || undefined}
                    value={form.data.ongoing ? '' : form.data.ends_on}
                    disabled={form.data.ongoing}
                    onChange={(event) =>
                        form.setData('ends_on', event.target.value)
                    }
                    className={cn(fieldClasses, 'disabled:opacity-50')}
                />
                <InputError message={form.errors.ends_on} className="mt-2" />
            </div>
            <label className="flex h-12 items-center gap-2.5 text-[15px] text-foreground tablet:order-none">
                <input
                    type="checkbox"
                    checked={form.data.ongoing}
                    onChange={(event) =>
                        form.setData('ongoing', event.target.checked)
                    }
                    className="size-5 accent-primary"
                />
                Ongoing, no end date
            </label>
            <Button
                type="submit"
                disabled={form.processing || form.data.starts_on === ''}
                className="h-12 rounded-lg px-5 text-[15px]"
            >
                {form.processing ? 'Saving…' : 'Save'}
            </Button>
            <Button
                type="button"
                variant="ghost"
                className="h-12 rounded-lg px-4 text-[15px]"
                onClick={onDone}
            >
                Cancel
            </Button>
        </form>
    );
}

function SubscriptionRow({ subscription }: { subscription: Subscription }) {
    const locale = useLocale();
    const [editing, setEditing] = useState(false);
    const missingEnd = subscription.ends_on === null && !subscription.ongoing;

    return (
        <li className="py-4">
            <div className="flex items-center gap-4">
                <IconTile icon={subscription.icon} tint={subscription.color} />
                <div className="min-w-0 flex-1">
                    <p
                        className={cn(
                            'truncate text-base text-foreground',
                            subscription.ended && 'text-muted-foreground',
                        )}
                    >
                        {subscription.name}
                    </p>
                    {subscription.detail ? (
                        <p className="truncate text-sm text-foreground/80">
                            {subscription.detail}
                        </p>
                    ) : null}
                    <p className="mt-0.5 text-sm text-muted-foreground">
                        Started {formatDay(subscription.starts_on, locale)}
                        {' · '}
                        {subscription.ongoing ? (
                            'Ongoing'
                        ) : missingEnd ? (
                            <span className="inline-flex items-center gap-1 text-warning-foreground">
                                <CircleAlert
                                    className="size-3.5"
                                    strokeWidth={2}
                                    aria-hidden
                                />
                                No end date
                            </span>
                        ) : (
                            <>
                                {subscription.ended ? 'Ended' : 'Ends'}{' '}
                                {formatDay(
                                    subscription.ends_on as string,
                                    locale,
                                )}
                            </>
                        )}
                    </p>
                    <p className="mt-0.5 text-sm text-muted-foreground">
                        Paid {formatDay(subscription.paid_on, locale)}
                    </p>
                </div>
                <span className="shrink-0 text-base font-medium text-foreground amount">
                    {formatMoney(
                        subscription.amount,
                        subscription.currency,
                        locale,
                    )}
                </span>
                {!editing ? (
                    <button
                        type="button"
                        onClick={() => setEditing(true)}
                        className="inline-flex h-11 shrink-0 items-center gap-2 rounded-lg px-3 text-[15px] font-medium text-positive hover:bg-muted"
                        aria-label={`Edit dates for ${subscription.name}`}
                    >
                        <Pencil className="size-4" strokeWidth={1.75} />
                        <span className="max-tablet:sr-only">
                            {missingEnd ? 'Add end date' : 'Edit dates'}
                        </span>
                    </button>
                ) : null}
            </div>
            {editing ? (
                <DatesForm
                    subscription={subscription}
                    onDone={() => setEditing(false)}
                />
            ) : null}
        </li>
    );
}

export default function SubscriptionsIndex({
    subscriptions,
    categoryName,
}: Props) {
    const active = subscriptions.filter((subscription) => !subscription.ended);
    const ended = subscriptions.filter((subscription) => subscription.ended);
    const missing = subscriptions.filter(
        (subscription) =>
            subscription.ends_on === null && !subscription.ongoing,
    ).length;

    return (
        <AppLayout>
            <Head title="Subscriptions" />

            <PageHeader
                title="Subscriptions"
                description={`Expenses filed under ${categoryName}, each payment its own entry. Each starts on the day it was paid; add the date it ends, or mark it ongoing.`}
            />

            <div className="space-y-5 desk:space-y-6">
                {missing > 0 ? (
                    <p
                        role="status"
                        className="flex items-start gap-3 rounded-2xl bg-warning-surface px-4 py-3.5 text-[15px] text-warning-foreground"
                    >
                        <CircleAlert
                            className="mt-0.5 size-5 shrink-0"
                            strokeWidth={1.75}
                            aria-hidden
                        />
                        {missing === 1
                            ? '1 subscription has no end date yet.'
                            : `${missing} subscriptions have no end date yet.`}
                    </p>
                ) : null}

                <Panel title="Active">
                    {active.length === 0 ? (
                        <p className="text-base text-muted-foreground">
                            No subscriptions yet. File a payment under{' '}
                            {categoryName} (or one of its subcategories) and it
                            shows up here.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {active.map((subscription) => (
                                <SubscriptionRow
                                    key={subscription.id}
                                    subscription={subscription}
                                />
                            ))}
                        </ul>
                    )}
                </Panel>

                {ended.length > 0 ? (
                    <Panel title="Ended">
                        <ul className="divide-y divide-border">
                            {ended.map((subscription) => (
                                <SubscriptionRow
                                    key={subscription.id}
                                    subscription={subscription}
                                />
                            ))}
                        </ul>
                    </Panel>
                ) : null}
            </div>
        </AppLayout>
    );
}
