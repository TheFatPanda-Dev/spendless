import Landmark from 'lucide-react/dist/esm/icons/landmark.js';
import WalletIcon from 'lucide-react/dist/esm/icons/wallet.js';
import { useState } from 'react';
import { cn } from '@/lib/utils';

/**
 * The bank's or company's logo (from the bank, or stored by the server for known
 * institutions), with a drawn fallback: a wallet for cash, a bank otherwise.
 */
export default function BankLogo({
    src,
    name,
    provider,
    size = 'md',
    className,
}: {
    src: string | null | undefined;
    name: string;
    provider?: string | null;
    /** "sm" sits beside a line of text, in a list or field. */
    size?: 'sm' | 'md';
    className?: string;
}) {
    const small = size === 'sm';
    const [failed, setFailed] = useState(false);

    if (!src || failed) {
        const Icon = provider === 'manual' ? WalletIcon : Landmark;

        return (
            <span
                className={cn(
                    'flex shrink-0 items-center justify-center border border-border bg-card text-muted-foreground',
                    small ? 'size-6 rounded-md' : 'size-9 rounded-xl',
                    className,
                )}
            >
                <Icon
                    className={small ? 'size-3.5' : 'size-5'}
                    strokeWidth={1.75}
                />
            </span>
        );
    }

    return (
        <img
            src={src}
            alt=""
            aria-hidden="true"
            loading="lazy"
            onError={() => setFailed(true)}
            className={cn(
                'shrink-0 border border-border bg-white object-contain',
                small ? 'size-6 rounded-md p-0.5' : 'size-9 rounded-xl p-1',
                className,
            )}
            title={name}
        />
    );
}
