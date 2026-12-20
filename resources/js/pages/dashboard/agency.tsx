/**
 * Agency home. Kept deliberately simple: three things only.
 *   1. Search for a flight (the main job).
 *   2. See the wallet balance.
 *   3. See recent trips.
 * Everything else lives in the top menu, so nothing here competes for attention.
 */
import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronRight, Plane, Wallet } from 'lucide-react';
import FlightSearchForm from '@/components/aet/flight-search';
import { PlacePhoto } from '@/components/aet/photos';
import type { PhotoName } from '@/components/aet/photos';
import { CurrencyDisplay, EmptyState, StatusBadge } from '@/components/aet/ui';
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

/** Destination ideas shown as photo tiles; each opens the search page. */
const destinations: { name: string; place: string; photo: PhotoName }[] = [
    { name: 'Herat', place: 'City of the ancient citadel', photo: 'citadel' },
    { name: 'Mazar-i-Sharif', place: 'Home of the Blue Mosque', photo: 'pool' },
    { name: 'Balkh', place: 'The Green Mosque', photo: 'green' },
];

/** Picks a greeting from the visitor's local time. */
function greeting(): string {
    const hour = new Date().getHours();

    return hour < 12
        ? 'Good morning'
        : hour < 18
          ? 'Good afternoon'
          : 'Good evening';
}

export default function AgencyDashboard({
    agency,
    wallet,
    bookings,
    announcements,
}: Props) {
    // The server already enforces permissions; this only hides what the user could not use anyway.
    const { permissions } = usePage().props.auth;
    const can = (permission: string) => permissions.includes(permission);

    return (
        <>
            <Head title="Home" />

            {/* Greeting on the left, wallet balance on the right: one calm row. */}
            <section className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="font-display text-3xl font-extrabold tracking-tight text-ink">
                        {greeting()}, {agency.name}
                    </h1>
                    <p className="mt-1 text-soft">
                        Where would you like to send your travellers?
                    </p>
                </div>
                {wallet && (
                    <Link
                        href="/transactions"
                        className="flex items-center gap-3 rounded-2xl border border-blue-100 bg-brand-soft px-5 py-3 transition hover:shadow-md"
                    >
                        <Wallet className="size-5 text-brand" aria-hidden />
                        <span>
                            <span className="block text-xs text-soft">
                                Wallet balance
                            </span>
                            {/* Amounts are whole minor units; formatMoney does no floating-point maths. */}
                            <span className="font-display text-xl font-extrabold tabular-nums">
                                {formatMoney(wallet.available, wallet.currency)}
                            </span>
                        </span>
                    </Link>
                )}
            </section>

            {/* Notices from the platform owner, shown plainly. */}
            {announcements.map((a) => (
                <div
                    key={a.id}
                    className="rounded-2xl border border-blue-200 bg-brand-soft p-4 text-sm"
                >
                    <span className="font-semibold">{a.title}.</span> {a.body}
                </div>
            ))}

            {/* Search: the one big action on this page. */}
            {can('flights.search') && (
                <section
                    aria-label="Search flights"
                    className="rounded-3xl border border-line bg-surface p-5 shadow-lg shadow-blue-950/5 sm:p-7"
                >
                    <h2 className="mb-4 font-display text-xl font-extrabold">
                        Search flights
                    </h2>
                    <FlightSearchForm />
                </section>
            )}

            {/* Destination ideas: three photos, nothing else to read. */}
            {can('flights.search') && (
                <section aria-label="Popular destinations">
                    <h2 className="mb-3 font-display text-xl font-extrabold">
                        Popular destinations
                    </h2>
                    <div className="grid gap-4 sm:grid-cols-3">
                        {destinations.map((d) => (
                            <Link
                                key={d.name}
                                href="/flights"
                                className="group relative block overflow-hidden rounded-3xl"
                            >
                                <PlacePhoto
                                    name={d.photo}
                                    className="aspect-[4/3] w-full !rounded-3xl !border-0 transition duration-500 group-hover:scale-105"
                                />
                                {/* A soft white fade keeps the label readable on any photo. */}
                                <span className="absolute inset-x-0 bottom-0 bg-gradient-to-t from-white via-white/85 to-transparent p-4 pt-12">
                                    <span className="block font-display text-lg font-extrabold text-ink">
                                        {d.name}
                                    </span>
                                    <span className="text-sm text-soft">
                                        {d.place}
                                    </span>
                                </span>
                            </Link>
                        ))}
                    </div>
                </section>
            )}

            {/* Recent trips as simple cards; tap one to open it. */}
            <section aria-label="Your recent trips">
                <div className="mb-3 flex items-end justify-between">
                    <h2 className="font-display text-xl font-extrabold">
                        Recent trips
                    </h2>
                    <Link
                        href="/bookings"
                        className="flex items-center text-sm font-semibold text-brand hover:underline"
                    >
                        See all <ChevronRight className="size-4" aria-hidden />
                    </Link>
                </div>
                {bookings.length === 0 ? (
                    <div className="rounded-2xl border border-dashed border-line bg-surface p-6">
                        <EmptyState
                            title="No trips yet"
                            text="When you book a flight it will appear here."
                        />
                    </div>
                ) : (
                    <ul className="space-y-3">
                        {bookings.slice(0, 4).map((b) => (
                            <li key={b.id}>
                                <Link
                                    href={`/bookings/${b.id}`}
                                    className="flex items-center gap-4 rounded-2xl border border-line bg-surface p-4 transition hover:border-brand/40 hover:shadow-md"
                                >
                                    <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-brand-soft text-brand">
                                        <Plane
                                            className="size-5 -rotate-45"
                                            aria-hidden
                                        />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate font-display text-lg font-bold">
                                            {b.route}
                                        </span>
                                        <span className="text-xs text-soft">
                                            {b.reference}
                                        </span>
                                    </span>
                                    <span className="flex flex-col items-end gap-1">
                                        <CurrencyDisplay
                                            value={b.total}
                                            className="font-bold"
                                        />
                                        <StatusBadge status={b.status} />
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </>
    );
}
