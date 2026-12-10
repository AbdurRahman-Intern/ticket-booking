import { Head, Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    Clock,
    CreditCard,
    Megaphone,
    RotateCcw,
    Search,
    Ticket,
    TrendingUp,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import FlightSearchForm from '@/components/aet/flight-search';
import {
    HeroBanner,
    Panel,
    QuickActions,
    StatTile,
} from '@/components/aet/dashboard';
import type { Tone } from '@/components/aet/dashboard';
import {
    CurrencyDisplay,
    EmptyState,
    StatusBadge,
    WalletCard,
} from '@/components/aet/ui';
import { TransactionList } from '@/pages/dashboard/admin';
import { formatMoney } from '@/lib/format';
import type { MoneyValue, StatData } from '@/types';

type Props = {
    agency: { name: string; code: string; logo_path: string | null };
    wallet: {
        available: number;
        reserved: number;
        currency: string;
        pendingDeposits: number;
    } | null;
    stats: StatData[];
    bookings: {
        id: number;
        reference: string;
        route: string;
        status: string;
        total: MoneyValue;
    }[];
    transactions: {
        reference: string;
        type: string;
        description: string;
        amount: MoneyValue;
    }[];
    announcements: { id: number; title: string; body: string }[];
};

const statStyle: Record<string, { icon: LucideIcon; tone: Tone }> = {
    booking: { icon: BookOpen, tone: 'red' },
    ticket: { icon: Ticket, tone: 'blue' },
    clock: { icon: Clock, tone: 'amber' },
    refund: { icon: RotateCcw, tone: 'violet' },
    sales: { icon: TrendingUp, tone: 'green' },
};

export default function AgencyDashboard({
    agency,
    wallet,
    stats,
    bookings,
    transactions,
    announcements,
}: Props) {
    const { permissions } = usePage().props.auth;
    const quick = [
        {
            label: 'Search flights',
            href: '/flights',
            icon: Search,
            permission: 'flights.search',
        },
        {
            label: 'Register payment',
            href: '/deposits',
            icon: CreditCard,
            permission: 'deposits.create',
        },
        {
            label: 'My wallet',
            href: '/transactions',
            icon: Wallet,
            permission: 'wallet.view',
        },
        {
            label: 'My bookings',
            href: '/bookings',
            icon: BookOpen,
            permission: 'bookings.view',
        },
    ].filter((q) => permissions.includes(q.permission));

    return (
        <>
            <Head title="Dashboard" />
            <div className="grid gap-5 lg:grid-cols-12">
                <div className={wallet ? 'lg:col-span-7' : 'lg:col-span-12'}>
                    <HeroBanner
                        eyebrow={`Agency reference ${agency.code}`}
                        title={`Welcome, ${agency.name}`}
                        text="Search fares, hold funds from your wallet and issue tickets in a few steps."
                    />
                </div>
                {wallet && (
                    <div className="lg:col-span-5">
                        <WalletCard
                            available={wallet.available}
                            reserved={wallet.reserved}
                            currency={wallet.currency}
                            pending={wallet.pendingDeposits}
                        />
                    </div>
                )}
            </div>

            {announcements.map((a) => (
                <div
                    key={a.id}
                    className="flex gap-3 rounded-2xl border border-line bg-brand-soft p-4 text-sm"
                >
                    <Megaphone
                        className="size-4 shrink-0 text-brand"
                        aria-hidden
                    />
                    <p>
                        <span className="font-semibold">{a.title}.</span>{' '}
                        {a.body}
                    </p>
                </div>
            ))}

            {stats.length > 0 && (
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                    {stats.map((s) => {
                        const style = statStyle[s.icon] ?? statStyle.booking;
                        const value =
                            typeof s.value === 'number'
                                ? s.value.toLocaleString('en-US')
                                : formatMoney(s.value.amount, s.value.currency);

                        return (
                            <StatTile
                                key={s.label}
                                label={s.label}
                                value={value}
                                icon={style.icon}
                                tone={style.tone}
                            />
                        );
                    })}
                </div>
            )}

            {permissions.includes('flights.search') && (
                <Panel title="Search flights" icon={Search}>
                    <FlightSearchForm />
                </Panel>
            )}

            <div className="grid gap-5 lg:grid-cols-12">
                <Panel title="Quick actions" className="lg:col-span-4">
                    <QuickActions items={quick} />
                </Panel>
                <Panel
                    title="Recent bookings"
                    icon={BookOpen}
                    action={{ label: 'View all', href: '/bookings' }}
                    className="lg:col-span-8"
                >
                    {bookings.length === 0 && (
                        <EmptyState
                            title="No bookings yet"
                            text="Search for a flight to create your first booking."
                        />
                    )}
                    <ul className="divide-y divide-line">
                        {bookings.map((b) => (
                            <li key={b.id}>
                                <Link
                                    href={`/bookings/${b.id}`}
                                    className="flex items-center justify-between gap-3 py-2.5 text-sm hover:bg-slate-500/5"
                                >
                                    <span>
                                        <span className="block font-semibold">
                                            {b.route}
                                        </span>
                                        <span className="text-xs text-soft">
                                            {b.reference}
                                        </span>
                                    </span>
                                    <span className="flex items-center gap-2">
                                        <StatusBadge status={b.status} />
                                        <CurrencyDisplay
                                            value={b.total}
                                            className="font-semibold"
                                        />
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Panel>
            </div>

            {wallet && <TransactionList items={transactions} />}
        </>
    );
}
