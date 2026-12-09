/** Signed-in shell: collapsible sidebar, top bar and mobile drawer. */
import { Link, usePage } from '@inertiajs/react';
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
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Logo, ThemeToggle } from '@/components/aet/ui';
import { cn } from '@/lib/utils';

type Item = {
    label: string;
    href: string;
    icon: LucideIcon;
    permission?: string;
};
type Group = { title?: string; items: Item[] };

const item = (
    label: string,
    href: string,
    icon: LucideIcon,
    permission?: string,
): Item => ({ label, href, icon, permission });

const adminNav: Group[] = [
    {
        title: 'Overview',
        items: [item('Dashboard', '/dashboard', LayoutDashboard)],
    },
    {
        title: 'Agency management',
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
        items: [
            item('Sales Reports', '/reports?type=sales', LineChart),
            item('Financial Reports', '/reports?type=revenue', FileBarChart),
            item('Agency Reports', '/reports?type=agencies', BarChart3),
            item('Airline Reports', '/reports?type=airlines', PlaneTakeoff),
        ],
    },
    {
        title: 'Website management',
        items: [
            item('Public Website', '/admin/settings', Globe),
            item('Trusted Partners', '/admin/partners', Handshake),
            item('Contact Messages', '/admin/inquiries?type=contact', Mail),
            item('Announcements', '/admin/announcements', Megaphone),
        ],
    },
    {
        title: 'System',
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

export default function AppLayout({ children }: { children: ReactNode }) {
    const { url, props } = usePage();
    const { auth, unreadNotifications } = props;
    const [collapsed, setCollapsed] = useState(false);
    const [mobile, setMobile] = useState(false);
    const [menu, setMenu] = useState(false);

    // Hiding links is only for convenience; Laravel enforces every permission.
    const groups = (auth.isSuperAdmin ? adminNav : agencyNav).map((g) => ({
        ...g,
        items: g.items.filter(
            (i) => !i.permission || auth.permissions.includes(i.permission),
        ),
    }));
    const isActive = (href: string) =>
        href.includes('?')
            ? url === href
            : url.split('?')[0] === href || url.startsWith(`${href}/`);

    const sidebar = (small: boolean) => (
        <div className="flex h-full flex-col bg-navy text-slate-300">
            <div
                className={cn(
                    'flex h-16 shrink-0 items-center border-b border-white/10',
                    small ? 'justify-center' : 'px-4',
                )}
            >
                <Link href="/dashboard" aria-label="Dashboard">
                    <Logo light compact={small} />
                </Link>
            </div>
            <nav
                aria-label="Main"
                className="flex-1 space-y-4 overflow-y-auto p-3"
            >
                {groups.map((group, i) => (
                    <div key={group.title ?? i}>
                        {group.title && !small && (
                            <p className="mb-1 px-3 text-xs font-medium text-slate-500">
                                {group.title}
                            </p>
                        )}
                        {group.items.map(({ label, href, icon: Icon }) => (
                            <Link
                                key={label}
                                href={href}
                                title={small ? label : undefined}
                                aria-current={
                                    isActive(href) ? 'page' : undefined
                                }
                                onClick={() => setMobile(false)}
                                className={cn(
                                    'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors hover:bg-white/5 hover:text-white',
                                    small && 'justify-center',
                                    isActive(href) &&
                                        'bg-brand text-white hover:bg-brand',
                                )}
                            >
                                <Icon className="size-4 shrink-0" aria-hidden />
                                {small ? (
                                    <span className="sr-only">{label}</span>
                                ) : (
                                    label
                                )}
                            </Link>
                        ))}
                    </div>
                ))}
            </nav>
        </div>
    );

    return (
        <div className="flex min-h-screen">
            <aside
                className={cn(
                    'no-print sticky top-0 hidden h-screen shrink-0 transition-[width] lg:block',
                    collapsed ? 'w-[4.5rem]' : 'w-64',
                )}
            >
                {sidebar(collapsed)}
            </aside>
            {mobile && (
                <div className="fixed inset-0 z-40 flex lg:hidden">
                    <div className="w-64">{sidebar(false)}</div>
                    <button
                        type="button"
                        aria-label="Close menu"
                        onClick={() => setMobile(false)}
                        className="flex-1 bg-slate-950/50 p-4"
                    >
                        <X className="size-6 text-white" />
                    </button>
                </div>
            )}
            <div className="flex min-w-0 flex-1 flex-col">
                <header className="no-print sticky top-0 z-20 flex h-16 items-center gap-2 border-b border-line bg-surface px-4">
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
                        className="hidden cursor-pointer p-2 text-soft hover:text-ink lg:block"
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
                        <p className="truncate text-sm font-semibold">
                            {auth.agency?.name ?? 'Platform administration'}
                        </p>
                        {auth.agency && (
                            <p className="text-xs text-soft">
                                {auth.agency.code}
                            </p>
                        )}
                    </div>
                    <div className="ml-auto flex items-center gap-1">
                        <ThemeToggle />
                        <Link
                            href="/notifications"
                            aria-label={`Notifications, ${unreadNotifications} unread`}
                            className="relative grid size-9 place-items-center rounded-lg hover:bg-slate-500/10"
                        >
                            <Bell className="size-4" />
                            {unreadNotifications > 0 && (
                                <span className="absolute top-1 right-1 min-w-4 rounded-full bg-danger px-1 text-center text-[10px] font-bold text-white">
                                    {Math.min(unreadNotifications, 99)}
                                </span>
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
                                className="flex cursor-pointer items-center gap-2 rounded-lg p-1.5 hover:bg-slate-500/10"
                            >
                                <span className="grid size-7 place-items-center rounded-full bg-brand text-xs font-bold text-white">
                                    {auth.user.name.charAt(0)}
                                </span>
                                <span className="hidden text-sm font-medium sm:block">
                                    {auth.user.name}
                                </span>
                                <ChevronDown
                                    className="size-4 text-soft"
                                    aria-hidden
                                />
                            </button>
                            {menu && (
                                <div className="absolute right-0 mt-1 w-56 rounded-lg border border-line bg-surface p-1 shadow-xl">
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
                <main className="mx-auto w-full max-w-7xl flex-1 space-y-6 p-4 sm:p-6">
                    {children}
                </main>
            </div>
        </div>
    );
}
