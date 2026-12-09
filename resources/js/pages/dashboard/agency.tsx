import { Head, Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    CreditCard,
    Megaphone,
    Search,
    Ticket,
    Wallet,
} from 'lucide-react';
import FlightSearchForm from '@/components/aet/flight-search';
import {
    CurrencyDisplay,
    EmptyState,
    PageHeader,
    StatisticsCard,
    StatusBadge,
    WalletCard,
} from '@/components/aet/ui';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { TransactionList } from '@/pages/dashboard/admin';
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
            label: 'Search Flights',
            href: '/flights',
            icon: Search,
            permission: 'flights.search',
        },
        {
            label: 'Register Payment',
            href: '/deposits',
            icon: CreditCard,
            permission: 'deposits.create',
        },
        {
            label: 'View Wallet',
            href: '/transactions',
            icon: Wallet,
            permission: 'wallet.view',
        },
        {
            label: 'My Bookings',
            href: '/bookings',
            icon: BookOpen,
            permission: 'bookings.view',
        },
        {
            label: 'My Tickets',
            href: '/tickets',
            icon: Ticket,
            permission: 'bookings.view',
        },
    ].filter((q) => permissions.includes(q.permission));

    return (
        <>
            <Head title="Dashboard" />
            <PageHeader
                title={agency.name}
                description={`Agency reference ${agency.code}`}
            >
                {agency.logo_path && (
                    <img
                        src={`/storage/${agency.logo_path}`}
                        alt={`${agency.name} logo`}
                        className="h-10"
                    />
                )}
            </PageHeader>

            {announcements.map((a) => (
                <div
                    key={a.id}
                    className="flex gap-3 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm dark:border-blue-900 dark:bg-blue-950"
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

            {wallet && (
                <WalletCard
                    available={wallet.available}
                    reserved={wallet.reserved}
                    currency={wallet.currency}
                    pending={wallet.pendingDeposits}
                />
            )}

            <div className="flex flex-wrap gap-2">
                {quick.map(({ label, href, icon: Icon }) => (
                    <Link
                        key={label}
                        href={href}
                        className={buttonClasses('outline')}
                    >
                        <Icon /> {label}
                    </Link>
                ))}
            </div>

            {permissions.includes('flights.search') && (
                <Card className="p-5">
                    <FlightSearchForm />
                </Card>
            )}

            {stats.length > 0 && (
                <div className="grid grid-cols-2 gap-4 lg:grid-cols-5">
                    {stats.map((s) => (
                        <StatisticsCard key={s.label} stat={s} />
                    ))}
                </div>
            )}

            <div className="grid gap-4 lg:grid-cols-2">
                <Card className="p-5">
                    <h2 className="mb-2 text-sm font-semibold">
                        Recent bookings
                    </h2>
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
                                        <span className="block font-medium">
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
                </Card>
                {wallet && <TransactionList items={transactions} />}
            </div>
        </>
    );
}
