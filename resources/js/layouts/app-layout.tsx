/** Signed-in shell: light sidebar with collapsible groups, top bar with search, mobile drawer. */
import { Link, router, usePage } from '@inertiajs/react';
import {
    BadgeDollarSign,
    BarChart3,
    Bell,
    BookOpen,
    Building2,
    Calculator,
    ChevronDown,
    CreditCard,
    FileBarChart,
    Globe,
    Handshake,
    LayoutDashboard,
    LifeBuoy,
    LineChart,
    LogOut,
    Mail,
    MapPin,
    Megaphone,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
    Percent,
    Plane,
    PlaneTakeoff,
    Plug,
    ReceiptText,
    RotateCcw,
    ScrollText,
    Search,
    Settings,
    Shield,
    Ticket,
    UserCog,
    UserPlus,
    Users,
    Wallet,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { Logo, ThemeToggle } from '@/components/aet/ui';
import AgencyShell from '@/layouts/agency-shell';
import { cn } from '@/lib/utils';

type Item = {
    label: string;
    href: string;
    icon: LucideIcon;
    permission?: string;
};
type Group = { title: string; icon: LucideIcon; items: Item[] };

const item = (
    label: string,
    href: string,
    icon: LucideIcon,
    permission?: string,
): Item => ({ label, href, icon, permission });

const adminNav: Group[] = [
    {
        title: 'Overview',
        icon: LayoutDashboard,
        items: [item('Dashboard', '/dashboard', LayoutDashboard)],
    },
    {
        title: 'Agency management',
        icon: Building2,
        items: [
            item('Travel Agencies', '/admin/agencies', Building2),
            item('User Management', '/admin/users', UserCog),
            item(
                'Partner Applications',
                '/admin/inquiries?type=partner',
                UserPlus,
            ),
        ],
    },
    {
        title: 'Flight management',
        icon: Plane,
        items: [
            item('Airlines', '/admin/airlines', Plane),
            item('Airports', '/admin/airports', MapPin),
            item('API Suppliers', '/admin/suppliers', Plug),
            item('Search Flights', '/flights', Search),
            item('Bookings', '/bookings', BookOpen),
            item('Issued Tickets', '/tickets', Ticket),
            item('Passengers', '/passengers', Users),
        ],
    },
    {
        title: 'Financial management',
        icon: Wallet,
        items: [
            item('Agency Wallets', '/admin/wallets', Wallet),
            item('Deposit Requests', '/deposits', CreditCard),
            item('Transactions', '/transactions', ReceiptText),
            item('Service Fees', '/admin/fees', Percent),
            item(
                'Supplier Accounts',
                '/admin/supplier-accounts',
                BadgeDollarSign,
            ),
            item('Refunds', '/refunds', RotateCcw),
            item('Accounting', '/admin/accounting', Calculator),
        ],
    },
    {
        title: 'Reports',
        icon: BarChart3,
        items: [
            item('Sales Reports', '/reports?type=sales', LineChart),
            item('Financial Reports', '/reports?type=revenue', FileBarChart),
            item('Agency Reports', '/reports?type=agencies', BarChart3),
            item('Airline Reports', '/reports?type=airlines', PlaneTakeoff),
        ],
    },
    {
        title: 'Website management',
        icon: Globe,
        items: [
            item('Public Website', '/admin/settings', Globe),
            item('Trusted Partners', '/admin/partners', Handshake),
            item('Contact Messages', '/admin/inquiries?type=contact', Mail),
            item('Announcements', '/admin/announcements', Megaphone),
        ],
    },
    {
        title: 'System',
        icon: Settings,
        items: [
            item('Roles and Permissions', '/admin/roles', Shield),
            item('Notifications', '/notifications', Bell),
            item('Audit Logs', '/admin/audit-logs', ScrollText),
            item('Settings', '/settings/profile', Settings),
        ],
    },
];

const agencyNav: Group[] = [
    {
        title: 'Menu',
        icon: LayoutDashboard,
        items: [
            item('Dashboard', '/dashboard', LayoutDashboard),
            item('Search Flights', '/flights', Search, 'flights.search'),
            item('My Bookings', '/bookings', BookOpen, 'bookings.view'),
            item('My Tickets', '/tickets', Ticket, 'bookings.view'),
            item('Passengers', '/passengers', Users, 'passengers.manage'),
            item('My Wallet', '/transactions', Wallet, 'wallet.view'),
            item(
                'Register Payment',
                '/deposits',
                CreditCard,
                'deposits.create',
            ),
            item('Refund Requests', '/refunds', RotateCcw, 'bookings.view'),
            item('Employees', '/employees', UserCog, 'employees.manage'),
            item('Reports', '/reports', BarChart3, 'reports.view'),
            item(
                'Agency Profile',
                '/agency-profile',
                Building2,
                'agency.manage',
            ),
            item('Notifications', '/notifications', Bell),
            item('Support', '/support', LifeBuoy),
            item('Settings', '/settings/profile', Settings),
        ],
    },
];

function AdminShell({ children }: { children: ReactNode }) {
    const { url, props } = usePage();
    const { auth, unreadNotifications } = props;
    const [collapsed, setCollapsed] = useState(false);
    const [mobile, setMobile] = useState(false);
    const [menu, setMenu] = useState(false);
    const [query, setQuery] = useState('');
    const searchRef = useRef<HTMLInputElement>(null);

    // Hiding links is only for convenience; Laravel enforces every permission.
    const groups = (auth.isSuperAdmin ? adminNav : agencyNav)
        .map((g) => ({
            ...g,
            items: g.items.filter(
                (i) => !i.permission || auth.permissions.includes(i.permission),
            ),
        }))
        .filter((g) => g.items.length > 0);
    const isActive = (href: string) =>
        href.includes('?')
            ? url === href
            : url.split('?')[0] === href || url.startsWith(`${href}/`);
    const activeGroup = groups.find((g) =>
        g.items.some((i) => isActive(i.href)),
    );
    const current = activeGroup?.items.find((i) => isActive(i.href));
    const [open, setOpen] = useState<string[]>(
        activeGroup ? [activeGroup.title] : [],
    );
    const canSearch = auth.permissions.includes('bookings.view');

    // Keep the group of the page you are on open after navigating.
    useEffect(() => {
        if (activeGroup)
            setOpen((o) =>
                o.includes(activeGroup.title) ? o : [...o, activeGroup.title],
            );
    }, [activeGroup?.title]);

    // Ctrl+K (or Cmd+K) jumps to the search box.
    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                searchRef.current?.focus();
            }
        };
        document.addEventListener('keydown', onKey);

        return () => document.removeEventListener('keydown', onKey);
    }, []);

    const search = (event: FormEvent) => {
        event.preventDefault();
        if (query.trim()) router.get('/bookings', { search: query.trim() });
    };

    const isDashboard = url.split('?')[0] === '/dashboard';
    const title = isDashboard ? 'Dashboard' : (current?.label ?? 'ATAFlights');
    const subtitle = isDashboard
        ? auth.isSuperAdmin
            ? 'Platform overview, bookings, revenue and system status'
            : 'Your wallet, bookings and tickets at a glance'
        : (activeGroup?.title ?? '');

    const link = (i: Item, small: boolean, nested: boolean) => (
        <Link
            key={i.label}
            href={i.href}
            title={small ? i.label : undefined}
            aria-current={isActive(i.href) ? 'page' : undefined}
            onClick={() => setMobile(false)}
            className={cn(
                'flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition-colors',
                small && 'justify-center',
                nested && 'py-2 text-[13px] font-medium',
                isActive(i.href)
                    ? 'bg-brand text-white shadow-sm shadow-brand/30'
                    : 'text-ink/80 hover:bg-brand-soft hover:text-brand',
            )}
        >
            <i.icon className="size-[18px] shrink-0" aria-hidden />
            {small ? <span className="sr-only">{i.label}</span> : i.label}
        </Link>
    );

    const sidebar = (small: boolean) => (
        <div className="flex h-full flex-col border-r border-line bg-[var(--side)]">
            <div
                className={cn(
                    'flex h-[68px] shrink-0 items-center',
                    small ? 'justify-center' : 'px-5',
                )}
            >
                <Link href="/dashboard" aria-label="Dashboard">
                    <Logo compact={small} />
                </Link>
            </div>
            <nav
                aria-label="Main"
                className="flex-1 space-y-1 overflow-y-auto px-3 pb-3"
            >
                {groups.map((group) => {
                    const single =
                        group.items.length === 1 || group.title === 'Menu';
                    const expanded = open.includes(group.title);

                    if (single || small) {
                        // Flat list: single links, the agency menu, or the icon-only collapsed sidebar.
                        return single ? (
                            group.items.map((i) => link(i, small, false))
                        ) : (
                            <Link
                                key={group.title}
                                href={group.items[0].href}
                                title={group.title}
                                className={cn(
                                    'flex justify-center rounded-xl px-3 py-2.5',
                                    group === activeGroup
                                        ? 'bg-brand text-white'
                                        : 'text-ink/80 hover:bg-brand-soft hover:text-brand',
                                )}
                            >
                                <group.icon
                                    className="size-[18px]"
                                    aria-hidden
                                />
                                <span className="sr-only">{group.title}</span>
                            </Link>
                        );
                    }

                    return (
                        <div key={group.title}>
                            <button
                                type="button"
                                aria-expanded={expanded}
                                onClick={() =>
                                    setOpen(
                                        expanded
                                            ? open.filter(
                                                  (t) => t !== group.title,
                                              )
                                            : [...open, group.title],
                                    )
                                }
                                className={cn(
                                    'flex w-full cursor-pointer items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold hover:bg-brand-soft hover:text-brand',
                                    group === activeGroup
                                        ? 'text-brand'
                                        : 'text-ink/80',
                                )}
                            >
                                <group.icon
                                    className="size-[18px]"
                                    aria-hidden
                                />
                                <span className="flex-1 text-left">
                                    {group.title}
                                </span>
                                <ChevronDown
                                    className={cn(
                                        'size-4 text-soft transition-transform',
                                        expanded && 'rotate-180',
                                    )}
                                    aria-hidden
                                />
                            </button>
                            {expanded && (
                                <div className="mt-0.5 ml-5 space-y-0.5 border-l border-line pl-2">
                                    {group.items.map((i) =>
                                        link(i, false, true),
                                    )}
                                </div>
                            )}
                        </div>
                    );
                })}
            </nav>
            {!small && (
                <div className="p-3">
                    <div className="relative overflow-hidden rounded-2xl border border-blue-100 bg-gradient-to-b from-[#e8f1ff] via-[#f3f8ff] to-white p-4 text-ink">
                        <Plane
                            aria-hidden
                            className="absolute top-3 -right-3 size-24 -rotate-12 text-brand/15"
                            strokeWidth={1.2}
                        />
                        <p className="relative font-display text-lg leading-tight font-extrabold">
                            {auth.isSuperAdmin
                                ? 'Connect suppliers'
                                : 'Need help?'}
                        </p>
                        <p className="relative mt-1 mb-3 text-xs text-soft">
                            {auth.isSuperAdmin
                                ? 'Add and test airline provider connections.'
                                : 'Our team supports partner agencies directly.'}
                        </p>
                        <Link
                            href={
                                auth.isSuperAdmin
                                    ? '/admin/suppliers'
                                    : '/support'
                            }
                            className="relative block rounded-lg bg-brand px-3 py-2 text-center text-xs font-bold text-white hover:bg-brand-dark"
                        >
                            {auth.isSuperAdmin
                                ? 'Manage suppliers'
                                : 'Contact support'}
                        </Link>
                    </div>
                </div>
            )}
        </div>
    );

    return (
        <div className="flex min-h-screen">
            <aside
                className={cn(
                    'no-print sticky top-0 hidden h-screen shrink-0 transition-[width] lg:block',
                    collapsed ? 'w-[4.75rem]' : 'w-64',
                )}
            >
                {sidebar(collapsed)}
            </aside>
            {mobile && (
                <div className="fixed inset-0 z-40 flex lg:hidden">
                    <div className="w-72 max-w-[85vw]">{sidebar(false)}</div>
                    <button
                        type="button"
                        aria-label="Close menu"
                        onClick={() => setMobile(false)}
                        className="flex-1 bg-slate-900/25 p-4"
                    >
                        <X className="size-6 text-white" />
                    </button>
                </div>
            )}
            <div className="flex min-w-0 flex-1 flex-col">
                <header className="no-print sticky top-0 z-20 flex h-[68px] items-center gap-3 border-b border-line bg-surface/95 px-4 backdrop-blur">
                    <button
                        type="button"
                        className="cursor-pointer p-2 lg:hidden"
                        aria-label="Open menu"
                        onClick={() => setMobile(true)}
                    >
                        <Menu className="size-5" />
                    </button>
                    <button
                        type="button"
                        className="hidden cursor-pointer rounded-lg p-2 text-soft hover:bg-slate-500/10 hover:text-ink lg:block"
                        aria-label={
                            collapsed ? 'Expand sidebar' : 'Collapse sidebar'
                        }
                        onClick={() => setCollapsed(!collapsed)}
                    >
                        {collapsed ? (
                            <PanelLeftOpen className="size-5" />
                        ) : (
                            <PanelLeftClose className="size-5" />
                        )}
                    </button>
                    <div className="min-w-0">
                        <p className="truncate font-display text-lg leading-tight font-extrabold">
                            {title}
                        </p>
                        <p className="hidden truncate text-xs text-soft sm:block">
                            {subtitle}
                        </p>
                    </div>
                    {canSearch && (
                        <form
                            onSubmit={search}
                            role="search"
                            className="mx-auto hidden max-w-md flex-1 md:block"
                        >
                            <label className="relative block">
                                <span className="sr-only">
                                    Search bookings by reference or PNR
                                </span>
                                <Search
                                    className="pointer-events-none absolute top-2.5 left-3 size-4 text-soft"
                                    aria-hidden
                                />
                                <input
                                    ref={searchRef}
                                    value={query}
                                    onChange={(e) => setQuery(e.target.value)}
                                    placeholder="Search bookings by reference or PNR…"
                                    className="h-10 w-full rounded-xl border border-line bg-page pr-16 pl-9 text-sm outline-none placeholder:text-soft focus:border-brand focus:ring-2 focus:ring-brand/20"
                                />
                                <kbd className="pointer-events-none absolute top-2 right-2 rounded-md border border-line bg-surface px-1.5 py-0.5 text-[11px] text-soft">
                                    Ctrl K
                                </kbd>
                            </label>
                        </form>
                    )}
                    <div className="ml-auto flex items-center gap-1">
                        <ThemeToggle />
                        <Link
                            href="/notifications"
                            aria-label={`Notifications, ${unreadNotifications} unread`}
                            className="relative grid size-9 place-items-center rounded-lg hover:bg-slate-500/10"
                        >
                            <Bell className="size-[18px]" />
                            {unreadNotifications > 0 && (
                                <span className="absolute top-1.5 right-1.5 size-2.5 rounded-full border-2 border-surface bg-brand" />
                            )}
                        </Link>
                        {!auth.isSuperAdmin && (
                            <Link
                                href="/support"
                                aria-label="Support"
                                className="grid size-9 place-items-center rounded-lg hover:bg-slate-500/10"
                            >
                                <LifeBuoy className="size-[18px]" />
                            </Link>
                        )}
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
                                className="flex cursor-pointer items-center gap-2.5 rounded-xl p-1.5 hover:bg-slate-500/10"
                            >
                                <span className="grid size-9 place-items-center rounded-full bg-brand text-sm font-bold text-white">
                                    {auth.user.name
                                        .split(' ')
                                        .map((w) => w[0])
                                        .slice(0, 2)
                                        .join('')}
                                </span>
                                <span className="hidden text-left leading-tight sm:block">
                                    <span className="block text-sm font-semibold">
                                        {auth.user.name}
                                    </span>
                                    <span className="block text-xs text-soft">
                                        {auth.isSuperAdmin
                                            ? 'Platform Owner'
                                            : (auth.agency?.name ?? '')}
                                    </span>
                                </span>
                                <ChevronDown
                                    className="size-4 text-soft"
                                    aria-hidden
                                />
                            </button>
                            {menu && (
                                <div className="absolute right-0 mt-1 w-56 rounded-xl border border-line bg-surface p-1 shadow-xl">
                                    <p className="truncate px-3 py-2 text-xs text-soft">
                                        {auth.user.email}
                                    </p>
                                    <Link
                                        href="/settings/profile"
                                        className="flex items-center gap-2 rounded-md px-3 py-2 text-sm hover:bg-slate-500/10"
                                    >
                                        <Settings className="size-4" /> Account
                                        settings
                                    </Link>
                                    <Link
                                        href="/logout"
                                        method="post"
                                        as="button"
                                        className="flex w-full cursor-pointer items-center gap-2 rounded-md px-3 py-2 text-sm hover:bg-slate-500/10"
                                    >
                                        <LogOut className="size-4" /> Log out
                                    </Link>
                                </div>
                            )}
                        </div>
                    </div>
                </header>
                <main className="mx-auto w-full max-w-[90rem] flex-1 space-y-5 p-4 sm:p-6">
                    {children}
                </main>
            </div>
        </div>
    );
}

/** Platform staff get the full back-office panel; agencies get a calmer, simpler experience. */
export default function AppLayout({ children }: { children: ReactNode }) {
    const { auth } = usePage().props;

    return auth.isSuperAdmin ? (
        <AdminShell>{children}</AdminShell>
    ) : (
        <AgencyShell>{children}</AgencyShell>
    );
}
