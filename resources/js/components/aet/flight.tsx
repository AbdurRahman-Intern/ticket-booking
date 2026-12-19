import { Link, usePage } from '@inertiajs/react';
import { BadgeCheck, ChevronDown, Luggage, Plane, XCircle } from 'lucide-react';
import { useState } from 'react';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { dayOf, duration, formatMoney, humanize, timeOf } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Offer, Slice } from '@/types';

/** Departure ----- plane ----- arrival, with stop markers. */
export function FlightTimeline({ slice }: { slice: Slice }) {
    const dayShift =
        slice.arriveAt.slice(0, 10) !== slice.departAt.slice(0, 10);

    return (
        <div className="flex items-center gap-3 sm:gap-5">
            <div>
                <p className="text-lg font-bold tabular-nums">
                    {timeOf(slice.departAt)}
                </p>
                <p className="text-xs font-semibold text-soft">
                    {slice.origin}
                </p>
            </div>
            <div className="min-w-24 flex-1 text-center">
                <p className="text-xs text-soft">
                    {duration(slice.durationMinutes)}
                </p>
                <div className="relative my-1 flex items-center justify-evenly border-t border-line">
                    {Array.from({ length: slice.stops }, (_, i) => (
                        <span
                            key={i}
                            className="-mt-1 size-2 rounded-full border-2 border-brand bg-surface"
                        />
                    ))}
                    {slice.stops === 0 && (
                        <Plane
                            className="-mt-2 size-4 rotate-45 bg-surface text-brand"
                            aria-hidden
                        />
                    )}
                </div>
                <p
                    className={cn(
                        'text-xs font-medium',
                        slice.stops ? 'text-amber-600' : 'text-success',
                    )}
                >
                    {slice.stops === 0
                        ? 'Direct'
                        : `${slice.stops} stop${slice.stops > 1 ? 's' : ''} · ${slice.segments
                              .slice(0, -1)
                              .map((s) => s.destination)
                              .join(', ')}`}
                </p>
            </div>
            <div className="text-right">
                <p className="text-lg font-bold tabular-nums">
                    {timeOf(slice.arriveAt)}
                    {dayShift && (
                        <sup className="ml-0.5 text-[10px] text-amber-600">
                            +day
                        </sup>
                    )}
                </p>
                <p className="text-xs font-semibold text-soft">
                    {slice.destination}
                </p>
            </div>
        </div>
    );
}

export function Itinerary({ slices }: { slices: Slice[] }) {
    return (
        <div className="space-y-5">
            {slices.map((slice) => (
                <section key={slice.departAt + slice.origin}>
                    <h3 className="mb-2 text-sm font-semibold">
                        {slice.origin} → {slice.destination} ·{' '}
                        {dayOf(slice.departAt)}
                    </h3>
                    <ol className="space-y-2 border-l-2 border-line pl-4 text-sm">
                        {slice.segments.map((s) => (
                            <li key={s.flightNumber + s.departAt}>
                                <p className="font-medium">
                                    {s.flightNumber}: {s.origin}{' '}
                                    {timeOf(s.departAt)} → {s.destination}{' '}
                                    {timeOf(s.arriveAt)}
                                    <span className="ml-2 font-normal text-soft">
                                        {duration(s.durationMinutes)}
                                    </span>
                                </p>
                                {s.layoverMinutes > 0 && (
                                    <p className="text-xs text-amber-600">
                                        Layover in {s.destination}:{' '}
                                        {duration(s.layoverMinutes)}
                                    </p>
                                )}
                            </li>
                        ))}
                    </ol>
                </section>
            ))}
        </div>
    );
}

export function FlightResultCard({
    offer,
    canBook,
    badge,
}: {
    offer: Offer;
    canBook: boolean;
    badge?: string;
}) {
    const [open, setOpen] = useState(false);
    const signedIn = Boolean(usePage().props.auth.user);

    return (
        <Card className="overflow-hidden transition-shadow hover:shadow-md">
            <div className="flex flex-col gap-4 p-4 lg:flex-row lg:items-center">
                <div className="flex items-center gap-3 lg:w-48">
                    <span className="grid size-10 shrink-0 place-items-center rounded-lg bg-brand text-xs font-bold text-white">
                        {offer.airlineCode}
                    </span>
                    <div>
                        <p className="text-sm font-semibold">
                            {offer.airlineName}
                        </p>
                        <p className="text-xs text-soft">
                            {offer.slices[0].segments
                                .map((s) => s.flightNumber)
                                .join(' · ')}
                        </p>
                    </div>
                </div>
                <div className="flex-1 space-y-3">
                    {offer.slices.map((slice) => (
                        <FlightTimeline
                            key={slice.departAt + slice.origin}
                            slice={slice}
                        />
                    ))}
                </div>
                <div className="flex items-end justify-between gap-3 border-t border-line pt-3 lg:w-48 lg:flex-col lg:border-t-0 lg:border-l lg:pt-0 lg:pl-4">
                    <div className="lg:text-right">
                        <p className="text-xl font-bold tabular-nums">
                            {formatMoney(offer.price.total, offer.currency)}
                        </p>
                        <p className="text-xs text-soft">
                            incl.{' '}
                            {formatMoney(
                                offer.price.serviceFee,
                                offer.currency,
                            )}{' '}
                            service fee
                        </p>
                    </div>
                    {canBook ? (
                        <Link
                            href={`/book/${offer.id}`}
                            className={buttonClasses('default', 'sm')}
                        >
                            Select
                        </Link>
                    ) : signedIn ? (
                        <span className="text-xs text-soft">View only</span>
                    ) : (
                        <Link
                            href="/login"
                            className={buttonClasses('outline', 'sm')}
                        >
                            Agency login to book
                        </Link>
                    )}
                </div>
            </div>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line bg-slate-500/5 px-4 py-2 text-xs text-soft">
                {badge && (
                    <span className="rounded-full bg-brand px-2 py-0.5 font-semibold text-white">
                        {badge}
                    </span>
                )}
                {offer.isDemo && (
                    <span className="rounded-full bg-amber-100 px-2 py-0.5 font-semibold text-amber-800">
                        DEMO DATA
                    </span>
                )}
                <span>{humanize(offer.cabin)}</span>
                <span className="flex items-center gap-1">
                    <Luggage className="size-3.5" aria-hidden /> {offer.baggage}
                </span>
                <span className="flex items-center gap-1">
                    {offer.refundable ? (
                        <BadgeCheck
                            className="size-3.5 text-success"
                            aria-hidden
                        />
                    ) : (
                        <XCircle className="size-3.5" aria-hidden />
                    )}
                    {offer.refundable ? 'Refundable' : 'Non-refundable'}
                </span>
                <button
                    type="button"
                    aria-expanded={open}
                    onClick={() => setOpen(!open)}
                    className="ml-auto flex cursor-pointer items-center gap-1 font-semibold text-brand"
                >
                    Flight details{' '}
                    <ChevronDown
                        className={cn(
                            'size-3.5 transition-transform',
                            open && 'rotate-180',
                        )}
                        aria-hidden
                    />
                </button>
            </div>
            {open && (
                <div className="space-y-4 border-t border-line p-4">
                    <Itinerary slices={offer.slices} />
                    <p className="text-sm text-soft">
                        {offer.fareConditions} Price and seats are confirmed
                        only when you book.
                    </p>
                </div>
            )}
        </Card>
    );
}
