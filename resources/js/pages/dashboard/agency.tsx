/**
 * Agency home. Designed to feel like a private travel desk, not a back-office report:
 * a calm welcome, search first, the wallet in plain sight, and clear reassurance.
 */
import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowUpRight,
    BadgeCheck,
    ChevronRight,
    CreditCard,
    LifeBuoy,
    Lock,
    Plane,
    ReceiptText,
    ShieldCheck,
    Ticket,
    Users,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import FlightSearchForm from '@/components/aet/flight-search';
import { Jetliner, SkyBackdrop } from '@/components/aet/sky';
import { CurrencyDisplay, EmptyState, StatusBadge } from '@/components/aet/ui';
import { formatMoney, humanize } from '@/lib/format';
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

function greeting(): string {
    const hour = new Date().getHours();

    return hour < 12
        ? 'Good morning'
        : hour < 18
          ? 'Good afternoon'
          : 'Good evening';
}

const reassurance: { icon: LucideIcon; title: string; text: string }[] = [
    {
        icon: BadgeCheck,
        title: 'Prices confirmed before you pay',
        text: 'We re-check every fare with the airline before your wallet is used.',
    },
    {
        icon: Lock,
        title: 'Private to your agency',
        text: 'Your travellers, trips and balance are visible only to your team.',
    },
    {
        icon: ReceiptText,
        title: 'Every payment on record',
        text: 'Each deposit, booking and refund appears in your statement.',
    },
];

export default function AgencyDashboard({
    agency,
    wallet,
    stats,
    bookings,
    transactions,
    announcements,
}: Props) {
    const { permissions } = usePage().props.auth;
    const can = (permission: string) => permissions.includes(permission);
    const shortcuts = [
        {
            label: 'Add funds',
            href: '/deposits',
            icon: CreditCard,
            permission: 'deposits.create',
        },
        {
            label: 'Issued tickets',
            href: '/tickets',
            icon: Ticket,
            permission: 'bookings.view',
        },
        {
            label: 'Travellers',
            href: '/passengers',
            icon: Users,
            permission: 'passengers.manage',
        },
        {
            label: 'Statement',
            href: '/transactions',
            icon: ReceiptText,
            permission: 'wallet.view',
        },
    ].filter((s) => can(s.permission));

    return (
        <>
            <Head title="Home" />

            {/* WELCOME AND WALLET: a light sky banner, so the first impression is calm and bright. */}
            <section className="relative isolate overflow-hidden rounded-[2rem] border border-blue-100 px-6 pt-8 pb-28 shadow-xl shadow-blue-900/5 sm:px-10 sm:pt-10">
                {/* Pale sky, clouds and a dotted flight path behind everything else. */}
                <SkyBackdrop />
                <div className="grid gap-8 lg:grid-cols-[1.3fr_1fr] lg:items-center">
                    {/* Left: greeting, reassurance and shortcuts. */}
                    <div>
                        <p className="inline-flex items-center gap-2 rounded-full border border-blue-200 bg-white/80 px-3 py-1 text-xs font-semibold text-brand backdrop-blur">
                            <ShieldCheck
                                className="size-4 text-emerald-600"
                                aria-hidden
                            />{' '}
                            Verified partner · {agency.code}
                        </p>
                        <h1 className="mt-4 font-display text-3xl font-extrabold tracking-tight text-ink sm:text-4xl">
                            {greeting()}, {agency.name}
                        </h1>
                        <p className="mt-2 max-w-md text-soft">
                            Your account is active. Search any route, and we
                            will confirm the price before a single payment is
                            taken.
                        </p>
                        {/* Shortcut chips; each one is only shown if the user has the permission. */}
                        {shortcuts.length > 0 && (
                            <div className="mt-6 flex flex-wrap gap-2">
                                {shortcuts.map((s) => (
                                    <Link
                                        key={s.href}
                                        href={s.href}
                                        className="inline-flex items-center gap-2 rounded-full border border-blue-200 bg-white/80 px-4 py-2 text-sm font-semibold text-brand backdrop-blur transition hover:bg-white hover:shadow-md"
                                    >
                                        <s.icon
                                            className="size-4"
                                            aria-hidden
                                        />
                                        {s.label}
                                    </Link>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Right: an aircraft above the wallet balance card (aircraft hidden on small screens). */}
                    <div>
                        <Jetliner className="mb-3 ml-auto hidden w-60 -rotate-[4deg] drop-shadow-xl lg:block" />
                        {wallet && (
                            <div className="rounded-3xl border border-white bg-white/90 p-6 shadow-xl shadow-blue-900/10 backdrop-blur-md">
                                <p className="flex items-center gap-2 text-sm text-soft">
                                    <Wallet className="size-4" aria-hidden />{' '}
                                    Wallet balance
                                </p>
                                {/* The balance is a number in minor units formatted by formatMoney (no floating point maths). */}
                                <p className="mt-1 font-display text-4xl font-extrabold tracking-tight text-ink tabular-nums">
                                    {formatMoney(
                                        wallet.available,
                                        wallet.currency,
                                    )}
                                </p>
                                <dl className="mt-4 flex gap-8 border-t border-line pt-4 text-sm">
                                    <div>
                                        <dt className="text-soft">
                                            Held for trips
                                        </dt>
                                        <dd className="font-semibold tabular-nums">
                                            {formatMoney(
                                                wallet.reserved,
                                                wallet.currency,
                                            )}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-soft">
                                            Awaiting approval
                                        </dt>
                                        <dd className="font-semibold tabular-nums">
                                            {formatMoney(
                                                wallet.pendingDeposits,
                                                wallet.currency,
                                            )}
                                        </dd>
                                    </div>
                                </dl>
                            </div>
                        )}
                    </div>
                </div>
            </section>

            {/* Search sits on top of the welcome so it is the first thing to do */}
            {can('flights.search') && (
                <section
                    aria-label="Search flights"
                    className="relative z-10 -mt-24 rounded-3xl border border-line bg-surface p-5 shadow-2xl shadow-blue-950/10 sm:p-7"
                >
                    <h2 className="mb-4 font-display text-xl font-extrabold">
                        Where are your travellers going?
                    </h2>
                    <FlightSearchForm />
                </section>
            )}

            {announcements.map((a) => (
                <div
                    key={a.id}
                    className="rounded-2xl border border-blue-200 bg-brand-soft p-4 text-sm"
                >
                    <span className="font-semibold">{a.title}.</span> {a.body}
                </div>
            ))}

            {/* Reassurance */}
            <section
                aria-label="How we look after your agency"
                className="grid gap-4 sm:grid-cols-3"
            >
                {reassurance.map((r) => (
                    <div
                        key={r.title}
                        className="flex gap-4 rounded-2xl border border-line bg-surface p-5"
                    >
                        <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-brand-soft text-brand">
                            <r.icon className="size-5" aria-hidden />
                        </span>
                        <div>
                            <p className="font-semibold">{r.title}</p>
                            <p className="mt-0.5 text-sm text-soft">{r.text}</p>
                        </div>
                    </div>
                ))}
            </section>

            <div className="grid gap-6 lg:grid-cols-[1.6fr_1fr]">
                {/* Trips as cards, not table rows */}
                <section aria-label="Your recent trips">
                    <div className="mb-3 flex items-end justify-between">
                        <h2 className="font-display text-xl font-extrabold">
                            Your recent trips
                        </h2>
                        <Link
                            href="/bookings"
                            className="flex items-center text-sm font-semibold text-brand hover:underline"
                        >
                            See all{' '}
                            <ChevronRight className="size-4" aria-hidden />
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
                            {bookings.map((b) => (
                                <li key={b.id}>
                                    <Link
                                        href={`/bookings/${b.id}`}
                                        className="flex items-center gap-4 rounded-2xl border border-line bg-surface p-4 transition hover:border-brand/40 hover:shadow-lg hover:shadow-blue-950/5"
                                    >
                                        <span className="grid size-12 shrink-0 place-items-center rounded-xl bg-brand-soft text-brand">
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
                                                Reference {b.reference}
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

                <aside className="space-y-6">
                    {/* At a glance, one calm card instead of a wall of tiles */}
                    {stats.length > 0 && (
                        <section
                            aria-label="At a glance"
                            className="rounded-2xl border border-line bg-surface p-5"
                        >
                            <h2 className="mb-3 font-display text-lg font-extrabold">
                                At a glance
                            </h2>
                            <dl className="grid grid-cols-2 gap-x-4 gap-y-4">
                                {stats.slice(0, 4).map((s) => (
                                    <div key={s.label}>
                                        <dt className="text-xs text-soft">
                                            {s.label}
                                        </dt>
                                        <dd className="font-display text-2xl font-extrabold tabular-nums">
                                            {typeof s.value === 'number'
                                                ? s.value.toLocaleString(
                                                      'en-US',
                                                  )
                                                : formatMoney(
                                                      s.value.amount,
                                                      s.value.currency,
                                                  )}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </section>
                    )}

                    {wallet && (
                        <section
                            aria-label="Recent wallet activity"
                            className="rounded-2xl border border-line bg-surface p-5"
                        >
                            <div className="mb-3 flex items-center justify-between">
                                <h2 className="font-display text-lg font-extrabold">
                                    Wallet activity
                                </h2>
                                <Link
                                    href="/transactions"
                                    className="text-sm font-semibold text-brand hover:underline"
                                >
                                    Statement
                                </Link>
                            </div>
                            {transactions.length === 0 ? (
                                <p className="text-sm text-soft">
                                    Nothing yet. Add funds to get started.
                                </p>
                            ) : (
                                <ul className="space-y-3">
                                    {transactions.slice(0, 5).map((t) => {
                                        const credit = t.amount.amount >= 0;

                                        return (
                                            <li
                                                key={t.reference}
                                                className="flex items-center gap-3 text-sm"
                                            >
                                                <span
                                                    className={`grid size-8 shrink-0 place-items-center rounded-full ${credit ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'}`}
                                                >
                                                    {credit ? (
                                                        <ArrowDownLeft
                                                            className="size-4"
                                                            aria-hidden
                                                        />
                                                    ) : (
                                                        <ArrowUpRight
                                                            className="size-4"
                                                            aria-hidden
                                                        />
                                                    )}
                                                </span>
                                                <span className="min-w-0 flex-1">
                                                    <span className="block truncate font-medium">
                                                        {t.description ||
                                                            humanize(t.type)}
                                                    </span>
                                                    <span className="text-xs text-soft">
                                                        {humanize(t.type)}
                                                    </span>
                                                </span>
                                                <CurrencyDisplay
                                                    value={t.amount}
                                                    className="font-semibold"
                                                />
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                        </section>
                    )}

                    {/* Support card: light blue, with a small aircraft for a friendly, travel-themed feel. */}
                    <section className="relative overflow-hidden rounded-2xl border border-blue-100 bg-gradient-to-br from-[#e8f1ff] to-white p-5">
                        <Plane
                            aria-hidden
                            className="absolute -right-3 -bottom-4 size-24 -rotate-12 text-brand/10"
                            strokeWidth={1.2}
                        />
                        <LifeBuoy className="size-6 text-brand" aria-hidden />
                        <p className="mt-2 font-display text-lg font-extrabold text-ink">
                            Need a hand?
                        </p>
                        <p className="mt-1 text-sm text-soft">
                            Our team supports partner agencies directly. Ask
                            about a booking, a refund or your account.
                        </p>
                        <Link
                            href="/support"
                            className="mt-4 inline-block rounded-full bg-brand px-4 py-2 text-sm font-bold text-white hover:bg-brand-dark"
                        >
                            Contact support
                        </Link>
                    </section>
                </aside>
            </div>
        </>
    );
}
