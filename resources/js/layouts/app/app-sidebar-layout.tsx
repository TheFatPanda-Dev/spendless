import { Link, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import Calculator from 'lucide-react/dist/esm/icons/calculator.js';
import ChartColumn from 'lucide-react/dist/esm/icons/chart-column.js';
import ChartPie from 'lucide-react/dist/esm/icons/chart-pie.js';
import Check from 'lucide-react/dist/esm/icons/check.js';
import CircleAlert from 'lucide-react/dist/esm/icons/circle-alert.js';
import Ellipsis from 'lucide-react/dist/esm/icons/ellipsis.js';
import LayoutGrid from 'lucide-react/dist/esm/icons/layout-grid.js';
import LogOut from 'lucide-react/dist/esm/icons/log-out.js';
import MessageSquareWarning from 'lucide-react/dist/esm/icons/message-square-warning.js';
import Moon from 'lucide-react/dist/esm/icons/moon.js';
import Repeat from 'lucide-react/dist/esm/icons/repeat.js';
import ShieldUser from 'lucide-react/dist/esm/icons/shield-user.js';
import Sun from 'lucide-react/dist/esm/icons/sun.js';
import TextAlignStart from 'lucide-react/dist/esm/icons/text-align-start.js';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import {
    AccountAvatar,
    AccountMenu,
    ADMIN_HREF,
    SETTINGS_HREF,
    ThemeSwitch,
    useAccount,
} from '@/components/account-menu';
import { BrandLockup, BrandSymbol } from '@/components/brand-lockup';
import { Breadcrumbs } from '@/components/breadcrumbs';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useInactivityLogout } from '@/hooks/use-inactivity-logout';
import { cn } from '@/lib/utils';
import { logout } from '@/routes';
import type { AppLayoutProps } from '@/types';

type Destination = {
    title: string;
    href: string;
    icon: LucideIcon;
    /** Other path prefixes that belong to this destination. */
    matches?: string[];
    /** Outside the Inertia app (the Filament admin): a full page load. */
    external?: boolean;
};

const SUBSCRIPTIONS_HREF = '/subscriptions';

const PRIMARY: Destination[] = [
    {
        title: 'Overview',
        href: '/dashboard',
        icon: LayoutGrid,
        // Accounts and statement imports are reached from the Overview's wallet card.
        matches: ['/accounts', '/imports'],
    },
    { title: 'Activity', href: '/activity', icon: TextAlignStart },
    { title: 'Budgets', href: '/budgets', icon: ChartPie },
    { title: 'Insights', href: '/insights', icon: ChartColumn },
    { title: 'Subscriptions', href: SUBSCRIPTIONS_HREF, icon: Repeat },
    { title: 'Salary calculation', href: '/salary', icon: Calculator },
];

/** Phone bottom tabs: the four most used places, the rest under More. */
const TAB_HREFS = ['/dashboard', '/activity', '/budgets', SUBSCRIPTIONS_HREF];
const TABS = PRIMARY.filter((destination) =>
    TAB_HREFS.includes(destination.href),
);
const MORE = PRIMARY.filter(
    (destination) => !TAB_HREFS.includes(destination.href),
);

/** Destinations that need the user's attention: subscriptions without an end date. */
function useNeedsAttention(): (destination: Destination) => string | null {
    const { subscriptionsMissingEnd } = usePage<{
        subscriptionsMissingEnd?: number;
    }>().props;
    const missing = subscriptionsMissingEnd ?? 0;

    return (destination) =>
        destination.href === SUBSCRIPTIONS_HREF && missing > 0
            ? missing === 1
                ? '1 subscription has no end date'
                : `${missing} subscriptions have no end date`
            : null;
}

/** A small orange exclamation mark after a menu label. */
function AttentionBadge({
    label,
    className,
}: {
    label: string;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex size-[18px] shrink-0 items-center justify-center rounded-full bg-orange-500 text-xs leading-none font-bold text-white dark:bg-orange-400 dark:text-black',
                className,
            )}
            title={label}
        >
            <span aria-hidden>!</span>
            <span className="sr-only">{label}</span>
        </span>
    );
}

function useIsActive(): (destination: Destination) => boolean {
    const { currentUrl } = useCurrentUrl();

    return (destination) =>
        [destination.href, ...(destination.matches ?? [])].some(
            (prefix) =>
                currentUrl === prefix || currentUrl.startsWith(`${prefix}/`),
        );
}

function RailLink({
    destination,
    active,
    compact,
    attention = null,
}: {
    destination: Destination;
    active: boolean;
    compact: boolean;
    attention?: string | null;
}) {
    const Icon = destination.icon;

    const className = cn(
        'group flex items-center rounded-xl text-[15px] transition-colors duration-150',
        compact
            ? 'min-h-14 flex-col justify-center gap-1 px-1 py-2 text-xs'
            : 'min-h-12 gap-3.5 px-4',
        active
            ? 'bg-sidebar-accent font-medium text-sidebar-accent-foreground'
            : 'text-muted-foreground hover:bg-sidebar-accent/50 hover:text-foreground',
    );
    const content = (
        <>
            <span className="relative shrink-0">
                <Icon className="size-[22px]" strokeWidth={1.75} />
                {attention && compact ? (
                    <AttentionBadge
                        label={attention}
                        className="absolute -top-1.5 -right-2.5 size-4 text-[11px]"
                    />
                ) : null}
            </span>
            <span
                className={cn(
                    'inline-flex items-center gap-1.5',
                    compact && 'leading-none',
                )}
            >
                {destination.title}
                {attention && !compact ? (
                    <AttentionBadge label={attention} />
                ) : null}
            </span>
        </>
    );

    if (destination.external) {
        return (
            <a href={destination.href} className={className}>
                {content}
            </a>
        );
    }

    return (
        <Link
            href={destination.href}
            prefetch
            aria-current={active ? 'page' : undefined}
            className={className}
        >
            {content}
        </Link>
    );
}

function Rail({ compact }: { compact: boolean }) {
    const isActive = useIsActive();
    const needsAttention = useNeedsAttention();

    return (
        <aside
            className={cn(
                'sticky top-0 hidden h-dvh shrink-0 flex-col border-r border-sidebar-border bg-sidebar',
                // Narrow rail on tablets, full one from desk up: never both.
                compact
                    ? 'w-[92px] px-2 py-5 tablet:flex desk:hidden'
                    : 'w-[230px] px-4 py-7 desk:flex',
            )}
        >
            <Link
                href="/dashboard"
                className={cn('mb-9 rounded-xl', compact ? 'mx-auto' : 'px-2')}
                aria-label="SpendLess overview"
            >
                {compact ? <BrandSymbol /> : <BrandLockup />}
            </Link>

            <nav aria-label="Main" className="flex flex-col gap-1.5">
                {PRIMARY.map((destination) => (
                    <RailLink
                        key={destination.href}
                        destination={destination}
                        active={isActive(destination)}
                        compact={compact}
                        attention={needsAttention(destination)}
                    />
                ))}
            </nav>

            <div className="mt-auto border-t border-sidebar-border pt-4">
                <AccountMenu compact={compact} />
            </div>
        </aside>
    );
}

const sheetRowClass =
    'flex min-h-12 w-full items-center gap-3.5 rounded-xl px-4 text-[15px] text-muted-foreground transition-colors hover:bg-accent/50 hover:text-foreground';

function PhoneTabs() {
    const isActive = useIsActive();
    const needsAttention = useNeedsAttention();
    const [moreOpen, setMoreOpen] = useState(false);
    const account = useAccount();
    const moreActive =
        account.settingsActive ||
        MORE.some((destination) => isActive(destination));
    const moreAttention =
        MORE.map((destination) => needsAttention(destination)).find(Boolean) ??
        null;

    return (
        <>
            <nav
                aria-label="Main"
                className="fixed inset-x-0 bottom-0 z-30 grid grid-cols-5 border-t border-border bg-background/95 px-1 pt-1.5 pb-[max(env(safe-area-inset-bottom),0.5rem)] backdrop-blur tablet:hidden"
            >
                {TABS.map((destination) => {
                    const Icon = destination.icon;
                    const active = isActive(destination);

                    return (
                        <Link
                            key={destination.href}
                            href={destination.href}
                            prefetch
                            aria-current={active ? 'page' : undefined}
                            className="flex min-h-14 flex-col items-center gap-1 text-xs"
                        >
                            <span
                                className={cn(
                                    'flex h-8 w-14 items-center justify-center rounded-full transition-colors',
                                    active
                                        ? 'bg-accent text-accent-foreground'
                                        : 'text-muted-foreground',
                                )}
                            >
                                <Icon
                                    className="size-[22px]"
                                    strokeWidth={1.75}
                                />
                            </span>
                            <span
                                className={
                                    active
                                        ? 'font-medium text-accent-foreground'
                                        : 'text-muted-foreground'
                                }
                            >
                                {destination.title}
                            </span>
                        </Link>
                    );
                })}
                <button
                    type="button"
                    onClick={() => setMoreOpen(true)}
                    className="flex min-h-14 flex-col items-center gap-1 text-xs"
                    aria-haspopup="dialog"
                >
                    <span
                        className={cn(
                            'flex h-8 w-14 items-center justify-center rounded-full',
                            moreActive
                                ? 'bg-accent text-accent-foreground'
                                : 'text-muted-foreground',
                        )}
                    >
                        <Ellipsis className="size-[22px]" strokeWidth={1.75} />
                    </span>
                    <span
                        className={cn(
                            'inline-flex items-center gap-1',
                            moreActive
                                ? 'font-medium text-accent-foreground'
                                : 'text-muted-foreground',
                        )}
                    >
                        More
                        {moreAttention ? (
                            <AttentionBadge label={moreAttention} />
                        ) : null}
                    </span>
                </button>
            </nav>

            <Sheet open={moreOpen} onOpenChange={setMoreOpen}>
                <SheetContent
                    side="bottom"
                    className="rounded-t-card px-4 pb-8"
                >
                    <SheetHeader className="px-1">
                        <SheetTitle>More</SheetTitle>
                        <SheetDescription className="sr-only">
                            Other places in SpendLess
                        </SheetDescription>
                    </SheetHeader>
                    <div className="flex flex-col gap-1">
                        {MORE.map((destination) => (
                            <div
                                key={destination.href}
                                onClick={() => setMoreOpen(false)}
                            >
                                <RailLink
                                    destination={destination}
                                    active={isActive(destination)}
                                    compact={false}
                                    attention={needsAttention(destination)}
                                />
                            </div>
                        ))}
                    </div>

                    <div
                        className={cn(
                            'flex flex-col gap-1',
                            MORE.length > 0 &&
                                'mt-2 border-t border-border pt-3',
                        )}
                    >
                        <Link
                            href={SETTINGS_HREF}
                            prefetch
                            onClick={() => setMoreOpen(false)}
                            aria-current={
                                account.settingsActive ? 'page' : undefined
                            }
                            className={cn(
                                'flex min-h-14 items-center gap-3.5 rounded-xl px-3 transition-colors',
                                account.settingsActive
                                    ? 'bg-sidebar-accent text-sidebar-accent-foreground'
                                    : 'hover:bg-accent/50',
                            )}
                        >
                            <AccountAvatar />
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-[15px] font-medium">
                                    {account.displayName}
                                </span>
                                <span className="block truncate text-sm text-muted-foreground">
                                    Profile and settings
                                </span>
                            </span>
                        </Link>
                        {account.isAdmin ? (
                            <a href={ADMIN_HREF} className={sheetRowClass}>
                                <ShieldUser
                                    className="size-[22px]"
                                    strokeWidth={1.75}
                                />
                                Admin
                            </a>
                        ) : null}
                        <button
                            type="button"
                            role="switch"
                            aria-checked={account.isDark}
                            onClick={account.toggleDark}
                            className={cn(sheetRowClass, 'text-left')}
                        >
                            {account.isDark ? (
                                <Moon
                                    className="size-[22px]"
                                    strokeWidth={1.75}
                                />
                            ) : (
                                <Sun
                                    className="size-[22px]"
                                    strokeWidth={1.75}
                                />
                            )}
                            Dark mode
                            <ThemeSwitch on={account.isDark} />
                        </button>
                        {account.reportHref ? (
                            <a
                                href={account.reportHref}
                                className={sheetRowClass}
                            >
                                <MessageSquareWarning
                                    className="size-[22px]"
                                    strokeWidth={1.75}
                                />
                                Report a problem
                            </a>
                        ) : null}
                        <Link
                            href={logout()}
                            as="button"
                            onClick={account.logOut}
                            className={cn(
                                sheetRowClass,
                                'text-left text-destructive hover:text-destructive',
                            )}
                        >
                            <LogOut
                                className="size-[22px]"
                                strokeWidth={1.75}
                            />
                            Log out
                        </Link>
                    </div>
                </SheetContent>
            </Sheet>
        </>
    );
}

/** Save confirmation / failure, announced to assistive technology (kit page 09). */
function Toast({
    message,
    variant,
}: {
    message: string;
    variant: 'success' | 'error';
}) {
    const [visible, setVisible] = useState(true);

    useEffect(() => {
        const timer = window.setTimeout(
            () => setVisible(false),
            variant === 'success' ? 4000 : 6000,
        );

        return () => window.clearTimeout(timer);
    }, [variant]);

    if (!visible) {
        return null;
    }

    const Icon = variant === 'success' ? Check : CircleAlert;

    return (
        <div
            role={variant === 'success' ? 'status' : 'alert'}
            className={cn(
                'fixed right-4 bottom-24 left-4 z-50 flex animate-in items-start gap-3 rounded-2xl px-4 py-3.5 text-[15px] shadow-[0_8px_24px_-12px_rgb(0_0_0/0.35)] duration-200 fade-in-0 slide-in-from-bottom-2 tablet:bottom-6 tablet:left-auto tablet:max-w-md',
                variant === 'success'
                    ? 'bg-hero text-hero-foreground'
                    : 'bg-error-surface text-destructive',
            )}
        >
            <Icon className="mt-0.5 size-5 shrink-0" strokeWidth={1.75} />
            <span>{message}</span>
        </div>
    );
}

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
    phoneAction,
}: AppLayoutProps & { children: ReactNode }) {
    useInactivityLogout();

    const { flash } = usePage<{
        flash?: { success?: string | null; error?: string | null };
    }>().props;

    return (
        <div className="flex min-h-dvh w-full bg-background">
            <Rail compact={false} />
            <Rail compact />

            <div className="flex min-w-0 flex-1 flex-col">
                <header className="sticky top-0 z-20 flex h-16 items-center justify-between border-b border-border bg-background/95 px-5 backdrop-blur tablet:hidden">
                    <Link href="/dashboard" aria-label="SpendLess overview">
                        <BrandLockup className="[&_img]:h-10" />
                    </Link>
                    {phoneAction}
                </header>

                <main className="mx-auto w-full max-w-[1200px] flex-1 px-5 pt-6 pb-28 tablet:px-6 tablet:pt-8 tablet:pb-12 desk:px-10 desk:pt-12">
                    {breadcrumbs.length > 1 ? (
                        <div className="mb-4">
                            <Breadcrumbs breadcrumbs={breadcrumbs} />
                        </div>
                    ) : null}
                    {children}
                </main>
            </div>

            <PhoneTabs />

            {flash?.success ? (
                <Toast
                    key={`success-${flash.success}`}
                    message={flash.success}
                    variant="success"
                />
            ) : null}
            {flash?.error ? (
                <Toast
                    key={`error-${flash.error}`}
                    message={flash.error}
                    variant="error"
                />
            ) : null}
        </div>
    );
}
