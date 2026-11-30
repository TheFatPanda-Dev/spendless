import { Link, router, usePage } from '@inertiajs/react';
import ChevronsUpDown from 'lucide-react/dist/esm/icons/chevrons-up-down.js';
import LogOut from 'lucide-react/dist/esm/icons/log-out.js';
import MessageSquareWarning from 'lucide-react/dist/esm/icons/message-square-warning.js';
import Moon from 'lucide-react/dist/esm/icons/moon.js';
import ShieldUser from 'lucide-react/dist/esm/icons/shield-user.js';
import Sun from 'lucide-react/dist/esm/icons/sun.js';
import UserRoundCog from 'lucide-react/dist/esm/icons/user-round-cog.js';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAppearance } from '@/hooks/use-appearance';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { clearInactivityLogoutState } from '@/hooks/use-inactivity-logout';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import { logout } from '@/routes';

export const SETTINGS_HREF = '/settings/profile';
export const ADMIN_HREF = '/admin';

/** Everything the account menu needs, shared by the rail menu and the phone sheet. */
export function useAccount() {
    const { auth, support_email: supportEmail } = usePage().props;
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const { currentUrl } = useCurrentUrl();
    const user = auth.user;
    const isDark = resolvedAppearance === 'dark';

    return {
        user,
        displayName: user.display_name ?? user.name,
        isAdmin: user.is_admin === true,
        isDark,
        toggleDark: () => updateAppearance(isDark ? 'light' : 'dark'),
        reportHref: supportEmail
            ? `mailto:${supportEmail}?subject=${encodeURIComponent('SpendLess: report a problem')}`
            : null,
        // A wallet's settings and history page is opened from Settings › Wallets.
        settingsActive: ['/settings', '/wallets'].some(
            (prefix) =>
                currentUrl === prefix || currentUrl.startsWith(`${prefix}/`),
        ),
        logOut: () => {
            clearInactivityLogoutState();
            router.flushAll();
        },
    };
}

export function AccountAvatar({ className }: { className?: string }) {
    const { user, displayName } = useAccount();
    const getInitials = useInitials();

    return (
        <Avatar className={cn('size-9 shrink-0 rounded-full', className)}>
            <AvatarImage src={user.avatar} alt="" />
            <AvatarFallback className="rounded-full bg-sidebar-accent text-sm font-medium text-sidebar-accent-foreground">
                {getInitials(displayName)}
            </AvatarFallback>
        </Avatar>
    );
}

/** A light/dark switch drawn with the brand colour; purely visual, the row owns the click. */
export function ThemeSwitch({ on }: { on: boolean }) {
    return (
        <span
            className={cn(
                'relative ml-auto inline-flex h-6 w-10 shrink-0 items-center rounded-full transition-colors duration-200',
                on ? 'bg-brand' : 'bg-input',
            )}
            aria-hidden
        >
            <span
                className={cn(
                    'size-[18px] rounded-full bg-white shadow-sm transition-transform duration-200',
                    on ? 'translate-x-[19px]' : 'translate-x-[3px]',
                )}
            />
        </span>
    );
}

const itemClass =
    'min-h-11 cursor-pointer gap-3 rounded-lg px-3 text-[15px] [&_svg:not([class*=size-])]:size-[18px]';

/** The person's name at the foot of the rail; opens profile, theme, admin, help and log out. */
export function AccountMenu({ compact }: { compact: boolean }) {
    const account = useAccount();

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                className={cn(
                    'group flex w-full items-center rounded-xl text-left text-[15px] outline-hidden transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-ring data-[state=open]:bg-sidebar-accent',
                    compact
                        ? 'min-h-14 justify-center px-1 py-2'
                        : 'min-h-14 gap-3 px-2.5 py-2',
                    account.settingsActive
                        ? 'bg-sidebar-accent text-sidebar-accent-foreground'
                        : 'text-foreground hover:bg-sidebar-accent/50',
                )}
                aria-label={
                    compact ? `Account: ${account.displayName}` : undefined
                }
                data-test="account-menu-trigger"
            >
                <AccountAvatar />
                {compact ? null : (
                    <>
                        <span className="min-w-0 flex-1 truncate font-medium">
                            {account.displayName}
                        </span>
                        <ChevronsUpDown
                            className="size-4 shrink-0 text-muted-foreground"
                            strokeWidth={1.75}
                        />
                    </>
                )}
            </DropdownMenuTrigger>

            <DropdownMenuContent
                side={compact ? 'right' : 'top'}
                align={compact ? 'end' : 'start'}
                sideOffset={8}
                className={cn(
                    'rounded-2xl p-1.5 shadow-[0_12px_32px_-12px_rgb(0_0_0/0.35)]',
                    compact
                        ? 'w-64'
                        : 'w-[max(var(--radix-dropdown-menu-trigger-width),15rem)]',
                )}
            >
                <div className="px-3 pt-2 pb-2.5">
                    <p className="truncate text-[15px] font-medium">
                        {account.displayName}
                    </p>
                    <p className="truncate text-sm text-muted-foreground">
                        {account.user.email}
                    </p>
                </div>
                <DropdownMenuSeparator className="mx-1.5" />

                <DropdownMenuItem asChild className={itemClass}>
                    <Link href={SETTINGS_HREF} prefetch>
                        <UserRoundCog strokeWidth={1.75} />
                        Profile and settings
                    </Link>
                </DropdownMenuItem>

                {account.isAdmin ? (
                    <DropdownMenuItem asChild className={itemClass}>
                        <a href={ADMIN_HREF}>
                            <ShieldUser strokeWidth={1.75} />
                            Admin
                        </a>
                    </DropdownMenuItem>
                ) : null}

                <DropdownMenuItem
                    className={itemClass}
                    role="menuitemcheckbox"
                    aria-checked={account.isDark}
                    onSelect={(event) => {
                        // Keep the menu open so the switch visibly flips.
                        event.preventDefault();
                        account.toggleDark();
                    }}
                    data-test="dark-mode-toggle"
                >
                    {account.isDark ? (
                        <Moon strokeWidth={1.75} />
                    ) : (
                        <Sun strokeWidth={1.75} />
                    )}
                    Dark mode
                    <ThemeSwitch on={account.isDark} />
                </DropdownMenuItem>

                {account.reportHref ? (
                    <DropdownMenuItem asChild className={itemClass}>
                        <a href={account.reportHref}>
                            <MessageSquareWarning strokeWidth={1.75} />
                            Report a problem
                        </a>
                    </DropdownMenuItem>
                ) : null}

                <DropdownMenuSeparator className="mx-1.5" />
                <DropdownMenuItem
                    asChild
                    variant="destructive"
                    className={itemClass}
                >
                    <Link
                        href={logout()}
                        as="button"
                        onClick={account.logOut}
                        className="w-full"
                        data-test="logout-button"
                    >
                        <LogOut strokeWidth={1.75} />
                        Log out
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
