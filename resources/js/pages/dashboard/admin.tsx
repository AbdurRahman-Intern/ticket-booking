import { Head, Link } from '@inertiajs/react';
import {
    Activity,
    Building2,
    CircleCheck,
    CircleAlert,
    Globe,
    Layers,
    Plane,
    Plug,
    Plus,
    ReceiptText,
    Search,
    ShieldCheck,
    Ticket,
    TrendingUp,
    Users,
    Wallet,
    BookOpen,
    BarChart3,
} from 'lucide-react';
import ChartCard, { TrendChart } from '@/components/aet/charts';
import type { ChartData } from '@/components/aet/charts';
import {
    Donut,
    FeatureList,
    HeroBanner,
    MiniBars,
    Panel,
    QuickActions,
    StatTile,
} from '@/components/aet/dashboard';
import { CurrencyDisplay, EmptyState, StatusBadge } from '@/components/aet/ui';
import { formatMoney } from '@/lib/format';
import type { MoneyValue, StatData } from '@/types';

type Props = {
    stats: StatData[];
    money: StatData[];
    charts: ChartData[];
    activity: { title: string; meta: string; subject: string | null }[];
    transactions: {
        reference: string;
        type: string;
        description: string;
        amount: MoneyValue;
    }[];
    statusBreakdown: { status: string; count: number }[];
    recentBookings: {
        id: number;
        reference: string;
        pnr: string | null;
        route: string;
        agency: string;
        total: MoneyValue;
        status: string;
        createdAt: string;
    }[];
    suppliers: {
        name: string;
        driver: string;
        active: boolean;
        environment: string;
        requests: number;
        errors: number;
    }[];
    apiUsage: { total: number; days: { label: string; value: number }[] };
    platformChecks: { label: string; value: string; ok: boolean }[];
};

const statusColor: Record<string, string> = {
    ticketed: '#2563eb',
    pending: '#f59e0b',
    reserved: '#0ea5e9',
    ticketing: '#f97316',
    reconciliation: '#8b5cf6',
    failed: '#6d28d9',
    cancelled: '#94a3b8',
    refunded: '#14b8a6',
};

export function TransactionList({ items }: { items: Props['transactions'] }) {
    return (
        <Panel title="Recent financial transactions" icon={ReceiptText}>
            {items.length === 0 && <EmptyState title="No transactions yet" />}
            <ul className="divide-y divide-line">
                {items.map((t) => (
                    <li
                        key={t.reference}
                        className="flex items-start justify-between gap-3 py-2.5 text-sm"
                    >
                        <span className="min-w-0">
                            <span className="block font-medium">
                                {t.description}
                            </span>
                            <span className="mt-1 flex flex-wrap items-center gap-2 text-xs text-soft">
                                {t.reference} <StatusBadge status={t.type} />
                            </span>
                        </span>
                        <CurrencyDisplay
                            value={t.amount}
                            className="shrink-0 font-semibold"
                        />
                    </li>
                ))}
            </ul>
        </Panel>
    );
}

export default function AdminDashboard({
    stats,
    money,
    charts,
    activity,
    transactions,
    statusBreakdown,
    recentBookings,
    suppliers,
    apiUsage,
    platformChecks,
}: Props) {
    const count = (label: string) =>
        (stats.find((s) => s.label === label)?.value as number | undefined) ??
        0;
    const [bookingsChart, ticketsChart, salesChart, revenueChart] = charts;
    const series = (c?: ChartData) => c?.data.map((d) => d.value);
    const activeSuppliers = suppliers.filter((s) => s.active).length;
    const moneyTiles = [
        {
            stat: money[0],
            icon: TrendingUp,
            tone: 'brand' as const,
            series: series(salesChart),
        },
        {
            stat: money[3],
            icon: Layers,
            tone: 'green' as const,
            series: series(revenueChart),
        },
        { stat: money[1], icon: Wallet, tone: 'blue' as const },
        { stat: money[2], icon: Plane, tone: 'violet' as const },
    ];
    const attention = [
        {
            label: 'Pending deposit requests',
            value: count('Pending deposit requests'),
            href: '/deposits',
        },
        {
            label: 'Pending refunds',
            value: count('Pending refunds'),
            href: '/refunds',
        },
        {
            label: 'Suspended agencies',
            value: count('Suspended agencies'),
            href: '/admin/agencies?status=suspended',
        },
    ];

    return (
        <>
            <Head title="Dashboard" />

            <div className="grid gap-5 lg:grid-cols-12">
                <div className="lg:col-span-9">
                    <HeroBanner
                        eyebrow="B2B flight booking platform"
                        title="Search. Book. Manage."
                        text="Run your partner agencies, wallets and supplier connections from one secure place."
                    />
                </div>
                <div className="lg:col-span-3">
                    <FeatureList
                        items={[
                            { icon: Layers, label: 'Multi-supplier ready' },
                            { icon: Building2, label: 'Multi-agency accounts' },
                            { icon: Wallet, label: 'Prepaid agency wallets' },
                            { icon: ShieldCheck, label: 'Secure and audited' },
                        ]}
                    />
                </div>
            </div>

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatTile
                    label="Total bookings"
                    value={count('Total bookings').toLocaleString('en-US')}
                    icon={BookOpen}
                    tone="brand"
                    series={series(bookingsChart)}
                />
                <StatTile
                    label="Tickets issued today"
                    value={count('Tickets issued today').toLocaleString(
                        'en-US',
                    )}
                    icon={Ticket}
                    tone="blue"
                    series={series(ticketsChart)}
                />
                <StatTile
                    label="Active agencies"
                    value={count('Active agencies').toLocaleString('en-US')}
                    icon={Building2}
                    tone="amber"
                    hint={`${count('Registered agencies')} registered`}
                    href="/admin/agencies"
                />
                <StatTile
                    label="Active suppliers"
                    value={activeSuppliers}
                    icon={Plug}
                    tone="violet"
                    hint={`${suppliers.length} configured`}
                    href="/admin/suppliers"
                />
            </div>

            <div className="grid gap-5 lg:grid-cols-12">
                <Panel
                    title="Bookings and tickets, last 14 days"
                    icon={BarChart3}
                    className="lg:col-span-5"
                >
                    {bookingsChart && ticketsChart && (
                        <TrendChart
                            bookings={bookingsChart.data}
                            tickets={ticketsChart.data}
                        />
                    )}
                </Panel>
                <Panel
                    title="Booking status"
                    icon={Activity}
                    className="lg:col-span-4"
                >
                    {statusBreakdown.length === 0 ? (
                        <EmptyState title="No bookings yet" />
                    ) : (
                        <Donut
                            label="Total"
                            items={statusBreakdown.map((s) => ({
                                label:
                                    s.status.charAt(0).toUpperCase() +
                                    s.status.slice(1),
                                count: s.count,
                                color: statusColor[s.status] ?? '#94a3b8',
                            }))}
                        />
                    )}
                </Panel>
                <div className="space-y-5 lg:col-span-3">
                    <Panel title="Platform status" icon={ShieldCheck}>
                        <ul className="space-y-2 text-sm">
                            {platformChecks.map((c) => (
                                <li
                                    key={c.label}
                                    className="flex items-center justify-between gap-2"
                                >
                                    <span className="flex items-center gap-2">
                                        {c.ok ? (
                                            <CircleCheck
                                                className="size-4 text-success"
                                                aria-hidden
                                            />
                                        ) : (
                                            <CircleAlert
                                                className="size-4 text-warning"
                                                aria-hidden
                                            />
                                        )}
                                        {c.label}
                                    </span>
                                    <span
                                        className={
                                            c.ok
                                                ? 'text-soft'
                                                : 'font-semibold text-warning'
                                        }
                                    >
                                        {c.value}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                    <Panel title="Quick actions">
                        <QuickActions
                            cols="grid-cols-2"
                            items={[
                                {
                                    label: 'Search flights',
                                    href: '/flights',
                                    icon: Search,
                                },
                                {
                                    label: 'Add agency',
                                    href: '/admin/agencies',
                                    icon: Plus,
                                },
                                {
                                    label: 'Deposits',
                                    href: '/deposits',
                                    icon: Wallet,
                                },
                                {
                                    label: 'Reports',
                                    href: '/reports',
                                    icon: BarChart3,
                                },
                            ]}
                        />
                    </Panel>
                </div>
            </div>

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {moneyTiles.map(({ stat, icon, tone, series: s }) => (
                    <StatTile
                        key={stat.label}
                        label={stat.label}
                        value={
                            typeof stat.value === 'number'
                                ? stat.value
                                : formatMoney(
                                      (stat.value as MoneyValue).amount,
                                      (stat.value as MoneyValue).currency,
                                  )
                        }
                        icon={icon}
                        tone={tone}
                        series={s}
                        hint={stat.hint}
                    />
                ))}
            </div>

            <div className="grid gap-5 lg:grid-cols-12">
                <Panel
                    title="Recent bookings"
                    icon={BookOpen}
                    action={{ label: 'View all', href: '/bookings' }}
                    className="lg:col-span-7"
                >
                    {recentBookings.length === 0 ? (
                        <EmptyState title="No bookings yet" />
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b border-line text-left text-xs text-soft">
                                        {[
                                            'Booking',
                                            'PNR',
                                            'Route',
                                            'Agency',
                                            'Amount',
                                            'Status',
                                        ].map((h) => (
                                            <th
                                                key={h}
                                                scope="col"
                                                className="px-2 py-2 font-semibold whitespace-nowrap"
                                            >
                                                {h}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {recentBookings.map((b) => (
                                        <tr
                                            key={b.id}
                                            className="border-b border-line last:border-0"
                                        >
                                            <td className="px-2 py-2.5">
                                                <Link
                                                    href={`/bookings/${b.id}`}
                                                    className="font-semibold text-brand hover:underline"
                                                >
                                                    {b.reference}
                                                </Link>
                                                <span className="block text-xs text-soft">
                                                    {b.createdAt}
                                                </span>
                                            </td>
                                            <td className="px-2 py-2.5 font-mono text-xs">
                                                {b.pnr ?? '—'}
                                            </td>
                                            <td className="px-2 py-2.5 whitespace-nowrap">
                                                {b.route}
                                            </td>
                                            <td className="px-2 py-2.5">
                                                {b.agency}
                                            </td>
                                            <td className="px-2 py-2.5 whitespace-nowrap">
                                                <CurrencyDisplay
                                                    value={b.total}
                                                />
                                            </td>
                                            <td className="px-2 py-2.5">
                                                <StatusBadge
                                                    status={b.status}
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Panel>
                <div className="min-w-0 space-y-5 lg:col-span-5">
                    <Panel
                        title="Supplier integrations"
                        icon={Plug}
                        action={{ label: 'View all', href: '/admin/suppliers' }}
                    >
                        {suppliers.length === 0 && (
                            <EmptyState title="No suppliers" />
                        )}
                        <ul className="space-y-3 text-sm">
                            {suppliers.map((s) => (
                                <li
                                    key={s.name}
                                    className="flex items-center justify-between gap-2"
                                >
                                    <span className="min-w-0">
                                        <span className="block truncate font-semibold">
                                            {s.name}
                                        </span>
                                        <span className="text-xs text-soft">
                                            {s.driver === 'mock'
                                                ? 'Demo data'
                                                : s.environment}{' '}
                                            · {s.requests} requests
                                        </span>
                                    </span>
                                    <span
                                        className={`flex items-center gap-1 text-xs font-semibold ${s.active ? 'text-success' : 'text-soft'}`}
                                    >
                                        <span
                                            className={`size-2 rounded-full ${s.active ? 'bg-success' : 'bg-slate-400'}`}
                                        />
                                        {s.active ? 'Active' : 'Off'}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                    <Panel title="Supplier API requests" icon={Globe}>
                        <p className="font-display text-3xl font-extrabold tabular-nums">
                            {apiUsage.total.toLocaleString('en-US')}
                        </p>
                        <p className="mb-3 text-xs text-soft">
                            requests in the last 30 days
                        </p>
                        <MiniBars values={apiUsage.days.map((d) => d.value)} />
                    </Panel>
                </div>
            </div>

            <div className="grid gap-4 sm:grid-cols-3">
                {attention.map((a) => (
                    <Link
                        key={a.label}
                        href={a.href}
                        className="flex items-center justify-between rounded-2xl border border-line bg-surface p-4 shadow-xs hover:border-brand"
                    >
                        <span className="flex items-center gap-3 text-sm font-semibold">
                            <Users className="size-4 text-brand" aria-hidden />
                            {a.label}
                        </span>
                        <span className="font-display text-xl font-extrabold tabular-nums">
                            {a.value}
                        </span>
                    </Link>
                ))}
            </div>

            <div className="grid gap-5 lg:grid-cols-2">
                {charts.slice(2).map((c, i) => (
                    <ChartCard key={c.title} chart={c} area={i === 1} />
                ))}
                <Panel title="Recent activity" icon={Activity}>
                    {activity.length === 0 && (
                        <EmptyState title="No activity yet" />
                    )}
                    <ul className="divide-y divide-line">
                        {activity.map((a, i) => (
                            <li key={i} className="py-2 text-sm">
                                <span className="font-medium capitalize">
                                    {a.title}
                                </span>{' '}
                                <span className="text-soft">{a.subject}</span>
                                <span className="block text-xs text-soft">
                                    {a.meta}
                                </span>
                            </li>
                        ))}
                    </ul>
                </Panel>
                <TransactionList items={transactions} />
            </div>
        </>
    );
}
