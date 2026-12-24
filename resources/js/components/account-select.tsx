import * as SelectPrimitive from '@radix-ui/react-select';
import Check from 'lucide-react/dist/esm/icons/check.js';
import ChevronDown from 'lucide-react/dist/esm/icons/chevron-down.js';
import { useId } from 'react';
import type { ReactNode } from 'react';
import BankLogo from '@/components/bank-logo';
import type { TransferAccountOption } from '@/components/transfer-link';

/** Radix reserves the empty string, so "Not chosen" needs a value of its own. */
const NOT_CHOSEN = 'none';

/**
 * A labelled field that picks one of the user's accounts, each with its bank's logo
 * (a native select can't show them).
 */
export function AccountSelect({
    label,
    accounts,
    value,
    onChange,
    disabled = false,
}: {
    label: string;
    accounts: TransferAccountOption[];
    value: number | null;
    onChange: (id: number | null) => void;
    disabled?: boolean;
}) {
    const id = useId();
    const selected = accounts.find((account) => account.id === value) ?? null;

    return (
        <div className="grid gap-2">
            <label htmlFor={id} className="text-[15px] text-muted-foreground">
                {label}
            </label>
            <SelectPrimitive.Root
                value={selected ? String(selected.id) : NOT_CHOSEN}
                onValueChange={(next) =>
                    onChange(next === NOT_CHOSEN ? null : Number(next))
                }
                disabled={disabled}
            >
                <SelectPrimitive.Trigger
                    id={id}
                    className="flex h-11 w-full items-center gap-2.5 rounded-lg border border-control/70 bg-card px-3.5 text-left text-[15px] text-foreground transition-colors hover:bg-muted/60 disabled:opacity-50"
                >
                    {selected ? <AccountLogo account={selected} /> : null}
                    <span className="min-w-0 flex-1 truncate">
                        <SelectPrimitive.Value>
                            {selected?.name ?? 'Not chosen'}
                        </SelectPrimitive.Value>
                    </span>
                    <ChevronDown
                        className="size-4 shrink-0 text-muted-foreground"
                        strokeWidth={1.75}
                    />
                </SelectPrimitive.Trigger>
                <SelectPrimitive.Portal>
                    <SelectPrimitive.Content
                        position="popper"
                        sideOffset={6}
                        collisionPadding={8}
                        className="z-50 max-h-[min(26rem,var(--radix-select-content-available-height))] w-(--radix-select-trigger-width) overflow-hidden rounded-xl border border-border bg-popover text-popover-foreground shadow-[0_8px_24px_-12px_rgb(0_0_0/0.35)]"
                    >
                        <SelectPrimitive.Viewport className="p-1.5">
                            <AccountItem value={NOT_CHOSEN} name="Not chosen" />
                            {accounts.map((account) => (
                                <AccountItem
                                    key={account.id}
                                    value={String(account.id)}
                                    name={account.name}
                                    logo={<AccountLogo account={account} />}
                                />
                            ))}
                        </SelectPrimitive.Viewport>
                    </SelectPrimitive.Content>
                </SelectPrimitive.Portal>
            </SelectPrimitive.Root>
        </div>
    );
}

function AccountItem({
    value,
    name,
    logo,
}: {
    value: string;
    name: string;
    logo?: ReactNode;
}) {
    return (
        <SelectPrimitive.Item
            value={value}
            className="flex min-h-8 cursor-default items-center gap-2.5 rounded-lg px-2.5 text-[15px] outline-hidden select-none data-highlighted:bg-muted data-[state=checked]:bg-accent data-[state=checked]:text-accent-foreground pointer-coarse:min-h-10"
        >
            {/* An empty slot keeps "Not chosen" in line with the account names. */}
            {logo ?? <span className="size-6 shrink-0" />}
            <span className="min-w-0 flex-1 truncate">
                <SelectPrimitive.ItemText>{name}</SelectPrimitive.ItemText>
            </span>
            <SelectPrimitive.ItemIndicator>
                <Check className="size-4 shrink-0" strokeWidth={2} />
            </SelectPrimitive.ItemIndicator>
        </SelectPrimitive.Item>
    );
}

function AccountLogo({ account }: { account: TransferAccountOption }) {
    return (
        <BankLogo
            src={account.logo}
            name={account.name}
            provider={account.provider}
            size="sm"
        />
    );
}
