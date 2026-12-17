/**
 * Layout for travel agencies. It is deliberately NOT a back-office panel:
 * a calm top bar, a few clear destinations and plenty of space, so partners feel looked after.
 * Permissions are only used to hide links; Laravel enforces every one of them.
 */
import { Link, router, usePage } from '@inertiajs/react';
import {
    BadgeCheck,
    Bell,
    BookOpen,
    Building2,
    ChevronDown,
    CreditCard,
    Home,
    LifeBuoy,
    Lock,
    LogOut,
    Menu,
    RotateCcw,
    Search,
    Settings,
    ShieldCheck,
    Ticket,
    UserCog,
    Users,
    Wallet,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Logo, ThemeToggle } from '@/components/aet/ui';
import { cn } from '@/lib/utils';

type NavLink = {
    label: string;
    href: string;
    icon: LucideIcon;
    permission?: string;
};
const nav = (
    label: string,
    href: string,
    icon: LucideIcon,
    permission?: string,
): NavLink => ({ label, href, icon, permission });

/** The places agencies use every day. */
const main: NavLink[] = [
    nav('Home', '/dashboard', Home),
    nav('Flights', '/flights', Search, 'flights.search'),
    nav('My trips', '/bookings', BookOpen, 'bookings.view'),
    nav('Wallet', '/transactions', Wallet, 'wallet.view'),
    nav('Travellers', '/passengers', Users, 'passengers.manage'),
];

/** Everything else lives under "More" so the top bar stays quiet. */
const more: NavLink[] = [
    nav('Issued tickets', '/tickets', Ticket, 'bookings.view'),
    nav('Add funds', '/deposits', CreditCard, 'deposits.create'),
    nav('Refund requests', '/refunds', RotateCcw, 'bookings.view'),
    nav('Reports', '/reports', Building2, 'reports.view'),
    nav('Team', '/employees', UserCog, 'employees.manage'),
    nav('Agency profile', '/agency-profile', Building2, 'agency.manage'),
    nav('Help and support', '/support', LifeBuoy),
];

export default function AgencyShell({ children }: { children: ReactNode }) {
    const { url, props } = usePage();
    const { auth, unreadNotifications } = props;
    const [mobile, setMobile] = useState(false);
    const [menu, setMenu] = useState(false);
    const [moreOpen, setMoreOpen] = useState(false);

    const allowed = (l: NavLink) =>
        !l.permission || auth.permissions.includes(l.permission);
    const primary = main.filter(allowed);
    const secondary = more.filter(allowed);
    const path = url.split('?')[0];
    const isActive = (href: string) =>
        path === href || (href !== '/dashboard' && path.startsWith(`${href}/`));
    const current = [...main, ...more].find((l) => isActive(l.href));
    const onHome = path === '/dashboard';
    const initials = auth.user.name
        .split(' ')
        .map((w) => w[0])
        .slice(0, 2)
        .join('');

    const pill = (l: NavLink) => (
        <Link
            key={l.href}
            href={l.href}
            aria-current={isActive(l.href) ? 'page' : undefined}
            onClick={() => setMobile(false)}
            className={cn(
                'rounded-full px-4 py-2 text-sm font-semibold transition-colors',
                isActive(l.href)
                    ? 'bg-brand text-white shadow-sm shadow-brand/30'
                    : 'text-ink/75 hover:bg-brand-soft hover:text-brand',
            )}
        >
            {l.label}
        </Link>
    );

    return (
        <div className="flex min-h-screen flex-col">
            <header className="no-print sticky top-0 z-30 border-b border-line bg-surface/90 backdrop-blur-xl">
                <div className="mx-auto flex h-[72px] max-w-7xl items-center gap-4 px-4 sm:px-6">
                    <button
                        type="button"
                        aria-label="Open menu"
                        onClick={() => setMobile(true)}
                        className="cursor-pointer rounded-lg p-2 lg:hidden"
                    >
                        <Menu className="size-5" />
                    </button>
                    <Link href="/dashboard" aria-label="Home">
                        <Logo />
                    </Link>
                    <nav
                        aria-label="Main"
                        className="mx-auto hidden items-center gap-1 lg:flex"
                    >
                        {primary.map(pill)}
                        {secondary.length > 0 && (
                            <div
                                className="relative"
                                onBlur={(e) =>
                                    !e.currentTarget.contains(
                                        e.relatedTarget,
                                    ) && setMoreOpen(false)
                                }
                            >
                                <button
                                    type="button"
                                    aria-expanded={moreOpen}
                                    onClick={() => setMoreOpen(!moreOpen)}
                                    className="flex cursor-pointer items-center gap-1 rounded-full px-4 py-2 text-sm font-semibold text-ink/75 hover:bg-brand-soft hover:text-brand"
                                >
                                    More <ChevronDown className="size-4" />
                                </button>
                                {moreOpen && (
                                    <div className="absolute left-0 mt-2 w-60 rounded-2xl border border-line bg-surface p-2 shadow-2xl shadow-slate-900/10">
                                        {secondary.map((l) => (
                                            <Link
                                                key={l.href}
                                                href={l.href}
                                                onClick={() =>
                                                    setMoreOpen(false)
                                                }
                                                className="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium hover:bg-brand-soft hover:text-brand"
                                            >
                                                <l.icon
                                                    className="size-4"
                                                    aria-hidden
                                                />
                                                {l.label}
                                            </Link>
                                        ))}
                                    </div>
                                )}
                            </div>
                        )}
                    </nav>
                    <div className="ml-auto flex items-center gap-1 lg:ml-0">
                        <span
                            title="This account is verified by ATAFlights. Every action is recorded in your agency's history."
                            className="mr-2 hidden items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 xl:flex dark:bg-emerald-950 dark:text-emerald-300"
                        >
                            <ShieldCheck className="size-4" aria-hidden />{' '}
                            Verified partner
                        </span>
                        <ThemeToggle />
                        <Link
                            href="/notifications"
                            aria-label={`Notifications, ${unreadNotifications} unread`}
                            className="relative grid size-10 place-items-center rounded-full hover:bg-slate-500/10"
                        >
                            <Bell className="size-[18px]" />
                            {unreadNotifications > 0 && (
                                <span className="absolute top-2 right-2.5 size-2.5 rounded-full border-2 border-surface bg-brand" />
                            )}
                        </Link>
                        <div
                            className="relative"
                            onBlur={(e) =>
                                !e.currentTarget.contains(e.relatedTarget) &&
                                setMenu(false)
                            }
                        >
                            <button
                                type="button"
                                aria-expanded={menu}
                                onClick={() => setMenu(!menu)}
                                className="flex cursor-pointer items-center gap-2 rounded-full p-1 pr-2 hover:bg-slate-500/10"
                            >
                                <span className="grid size-9 place-items-center rounded-full bg-gradient-to-br from-navy to-brand text-sm font-bold text-white">
                                    {initials}
                                </span>
                                <ChevronDown
                                    className="size-4 text-soft"
                                    aria-hidden
                                />
                            </button>
                            {menu && (
                                <div className="absolute right-0 mt-2 w-64 rounded-2xl border border-line bg-surface p-2 shadow-2xl shadow-slate-900/10">
                                    <div className="px-3 py-2">
                                        <p className="truncate text-sm font-semibold">
                                            {auth.user.name}
                                        </p>
                                        <p className="truncate text-xs text-soft">
                                            {auth.agency?.name}
                                        </p>
                                        <p className="mt-1 flex items-center gap-1 text-xs text-emerald-600">
                                            <BadgeCheck
                                                className="size-3.5"
                                                aria-hidden
                                            />{' '}
                                            Verified · {auth.agency?.code}
                                        </p>
                                    </div>
                                    <Link
                                        href="/settings/profile"
                                        className="flex items-center gap-2 rounded-xl px-3 py-2 text-sm hover:bg-brand-soft"
                                    >
                                        <Settings className="size-4" /> Account
                                        and security
                                    </Link>
                                    <Link
                                        href="/logout"
                                        method="post"
                                        as="button"
                                        className="flex w-full cursor-pointer items-center gap-2 rounded-xl px-3 py-2 text-sm hover:bg-brand-soft"
                                    >
                                        <LogOut className="size-4" /> Sign out
                                    </Link>
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </header>

            {mobile && (
                <div className="fixed inset-0 z-40 flex lg:hidden">
                    <div className="flex w-72 max-w-[85vw] flex-col gap-1 bg-surface p-4">
                        <div className="mb-3 flex items-center justify-between">
                            <Logo />
                            <button
                                type="button"
                                aria-label="Close menu"
                                onClick={() => setMobile(false)}
                                className="cursor-pointer p-1"
                            >
                                <X className="size-5" />
                            </button>
                        </div>
                        {[...primary, ...secondary].map((l) => (
                            <Link
                                key={l.href}
                                href={l.href}
                                onClick={() => setMobile(false)}
                                className={cn(
                                    'flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-semibold',
                                    isActive(l.href)
                                        ? 'bg-brand text-white'
                                        : 'hover:bg-brand-soft',
                                )}
                            >
                                <l.icon className="size-[18px]" aria-hidden />
                                {l.label}
                            </Link>
                        ))}
                    </div>
                    <button
                        type="button"
                        aria-label="Close menu"
                        onClick={() => setMobile(false)}
                        className="flex-1 bg-slate-950/50"
                    />
                </div>
            )}

            <main className="mx-auto w-full max-w-7xl flex-1 space-y-8 px-4 py-6 sm:px-6 sm:py-8">
                {!onHome && current && (
                    <div>
                        <h1 className="font-display text-2xl font-extrabold tracking-tight sm:text-3xl">
                            {current.label}
                        </h1>
                    </div>
                )}
                {children}
            </main>

            <footer className="no-print border-t border-line py-6 text-xs text-soft">
                <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 sm:px-6">
                    <span className="flex items-center gap-1.5">
                        <Lock className="size-3.5" aria-hidden /> Your agency's
                        data is private to your agency.
                    </span>
                    <span>
                        <Link href="/support" className="hover:text-brand">
                            Need help? Contact support
                        </Link>
                    </span>
                </div>
            </footer>
        </div>
    );
}
