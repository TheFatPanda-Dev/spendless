import { router, useForm, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import Banknote from 'lucide-react/dist/esm/icons/banknote.js';
import Building2 from 'lucide-react/dist/esm/icons/building-2.js';
import ChartCandlestick from 'lucide-react/dist/esm/icons/chart-candlestick.js';
import FileUp from 'lucide-react/dist/esm/icons/file-up.js';
import Landmark from 'lucide-react/dist/esm/icons/landmark.js';
import PiggyBank from 'lucide-react/dist/esm/icons/piggy-bank.js';
import Plus from 'lucide-react/dist/esm/icons/plus.js';
import { useMemo, useState } from 'react';
import AssetAccountDialog from '@/components/asset-account-dialog';
import IbkrConnectDialog from '@/components/ibkr-connect-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { openPlaidPopup } from '@/lib/bank-popup';
import { walletCurrencyOptions } from '@/lib/currency-options';
import {
    formatLocalizedDecimal,
    normalizeLocalizedNumber,
} from '@/lib/localized-number';

/** One way to add a wallet: an icon tile, a title and a short line on what it does. */
function MenuOption({
    icon: Icon,
    title,
    description,
    onSelect,
}: {
    icon: LucideIcon;
    title: string;
    description: string;
    onSelect: (event: Event) => void;
}) {
    return (
        <DropdownMenuItem
            onSelect={onSelect}
            className="cursor-pointer gap-3 rounded-xl px-2.5 py-2"
        >
            <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-sidebar-accent text-sidebar-accent-foreground">
                <Icon className="size-[18px]" strokeWidth={1.75} />
            </span>
            <span className="min-w-0">
                <span className="block text-[15px] leading-tight font-medium text-foreground">
                    {title}
                </span>
                <span className="block text-[13px] leading-tight text-muted-foreground">
                    {description}
                </span>
            </span>
        </DropdownMenuItem>
    );
}

type AddNewWalletMenuProps = {
    onConnectBank: () => void;
};

export default function AddNewWalletMenu({
    onConnectBank,
}: AddNewWalletMenuProps) {
    const [open, setOpen] = useState(false);
    const [manualDialogOpen, setManualDialogOpen] = useState(false);
    const [ibkrDialogOpen, setIbkrDialogOpen] = useState(false);
    const [assetDialogOpen, setAssetDialogOpen] = useState(false);
    const [startingBalanceInput, setStartingBalanceInput] = useState('');
    const page = usePage();
    const numberLocale =
        typeof page.props.number_locale === 'string'
            ? page.props.number_locale
            : 'en-GB';
    const focusClasses = 'border-input bg-background';
    const { data, setData, post, processing, errors, reset, clearErrors } =
        useForm({
            name: '',
            currency: 'EUR',
            starting_balance: '',
        });
    const startingBalancePlaceholder = useMemo(
        () => formatLocalizedDecimal('0', numberLocale),
        [numberLocale],
    );

    const closeManualDialog = (): void => {
        setManualDialogOpen(false);
        setStartingBalanceInput('');
        reset();
        clearErrors();
    };

    const submitManualWallet = (): void => {
        post('/wallets/manual', {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                closeManualDialog();
            },
        });
    };

    return (
        <>
            <DropdownMenu open={open} onOpenChange={setOpen}>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="outline"
                        className="h-11 rounded-lg px-3.5 text-[15px] font-normal"
                    >
                        <Plus className="size-4" strokeWidth={1.75} />
                        Add wallet
                    </Button>
                </DropdownMenuTrigger>

                <DropdownMenuContent
                    align="end"
                    sideOffset={8}
                    className="w-[19rem] rounded-2xl p-1.5 shadow-[0_12px_32px_-12px_rgb(0_0_0/0.35)]"
                >
                    <MenuOption
                        icon={Landmark}
                        title="Connect a bank account"
                        description="Live balance and transactions"
                        onSelect={() => {
                            setOpen(false);
                            onConnectBank();
                        }}
                    />
                    {page.props.plaid_enabled === true ? (
                        <MenuOption
                            icon={Building2}
                            title="Connect a UK bank"
                            description="Through Plaid"
                            onSelect={() => {
                                setOpen(false);
                                openPlaidPopup();
                            }}
                        />
                    ) : null}
                    <MenuOption
                        icon={FileUp}
                        title="Import bank statement"
                        description="CSV, Excel or OFX file from your bank"
                        onSelect={() => {
                            setOpen(false);
                            router.visit('/imports/new');
                        }}
                    />
                    <DropdownMenuSeparator className="mx-1.5" />
                    <MenuOption
                        icon={ChartCandlestick}
                        title="Connect Interactive Brokers"
                        description="Portfolio value from a Flex Query"
                        onSelect={(event) => {
                            event.preventDefault();
                            setOpen(false);
                            setIbkrDialogOpen(true);
                        }}
                    />
                    <MenuOption
                        icon={PiggyBank}
                        title="Add Cash ISA or pension"
                        description="Track a balance you update yourself"
                        onSelect={(event) => {
                            event.preventDefault();
                            setOpen(false);
                            setAssetDialogOpen(true);
                        }}
                    />
                    <MenuOption
                        icon={Banknote}
                        title="Add cash wallet"
                        description="Notes and coins in your pocket"
                        onSelect={(event) => {
                            event.preventDefault();
                            setOpen(false);
                            setManualDialogOpen(true);
                        }}
                    />
                </DropdownMenuContent>
            </DropdownMenu>

            <Dialog
                open={manualDialogOpen}
                onOpenChange={(nextOpen) => {
                    if (!nextOpen) {
                        closeManualDialog();

                        return;
                    }

                    setManualDialogOpen(true);
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Create cash wallet</DialogTitle>
                        <DialogDescription>
                            Add a manual wallet with its own currency and
                            optional starting balance.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="manual-wallet-name">
                                Wallet name
                            </Label>
                            <Input
                                id="manual-wallet-name"
                                value={data.name}
                                onChange={(event) =>
                                    setData('name', event.target.value)
                                }
                                placeholder="Cash Wallet"
                                className={focusClasses}
                            />
                            {errors.name ? (
                                <p className="text-xs text-destructive">
                                    {errors.name}
                                </p>
                            ) : null}
                        </div>

                        <div className="grid gap-2 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="manual-wallet-currency">
                                    Currency
                                </Label>
                                <select
                                    id="manual-wallet-currency"
                                    value={data.currency}
                                    onChange={(event) =>
                                        setData('currency', event.target.value)
                                    }
                                    className={`h-10 rounded-md border px-3 text-sm ${focusClasses}`}
                                >
                                    {walletCurrencyOptions.map(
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
                                {errors.currency ? (
                                    <p className="text-xs text-destructive">
                                        {errors.currency}
                                    </p>
                                ) : null}
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="manual-wallet-starting-balance">
                                    Starting balance (optional)
                                </Label>
                                <Input
                                    id="manual-wallet-starting-balance"
                                    type="text"
                                    inputMode="decimal"
                                    value={startingBalanceInput}
                                    onChange={(event) => {
                                        const nextValue = event.target.value;

                                        setStartingBalanceInput(nextValue);
                                        setData(
                                            'starting_balance',
                                            normalizeLocalizedNumber(
                                                nextValue,
                                                numberLocale,
                                            ),
                                        );
                                    }}
                                    onBlur={(event) => {
                                        const nextValue = event.target.value;

                                        if (nextValue.trim() === '') {
                                            return;
                                        }

                                        setStartingBalanceInput(
                                            formatLocalizedDecimal(
                                                nextValue,
                                                numberLocale,
                                            ),
                                        );
                                    }}
                                    placeholder={startingBalancePlaceholder}
                                    className={focusClasses}
                                />
                                {errors.starting_balance ? (
                                    <p className="text-xs text-destructive">
                                        {errors.starting_balance}
                                    </p>
                                ) : null}
                            </div>
                        </div>
                    </div>

                    <DialogFooter>
                        <Button
                            variant="outline"
                            type="button"
                            onClick={closeManualDialog}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            disabled={processing}
                            onClick={submitManualWallet}
                        >
                            {processing ? 'Creating...' : 'Create'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <IbkrConnectDialog
                open={ibkrDialogOpen}
                onOpenChange={setIbkrDialogOpen}
            />

            <AssetAccountDialog
                open={assetDialogOpen}
                onOpenChange={setAssetDialogOpen}
                mode={{ type: 'create' }}
            />
        </>
    );
}
