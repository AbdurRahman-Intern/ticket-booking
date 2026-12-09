import { Head, Link } from '@inertiajs/react';
import { Mail, Printer } from 'lucide-react';
import { Itinerary } from '@/components/aet/flight';
import { ActionButton } from '@/components/aet/form';
import {
    ErrorState,
    PageHeader,
    PriceBreakdown,
    StatusBadge,
} from '@/components/aet/ui';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { humanize } from '@/lib/format';
import type { ActionDef, PriceBreakdownData, Slice } from '@/types';

type Props = {
    booking: {
        id: number;
        reference: string;
        status: string;
        pnr: string | null;
        agency: string;
        createdBy: string;
        createdAt: string;
        contactEmail: string;
        contactPhone: string;
        failureReason: string | null;
        isDemo: boolean;
        offer: { airlineName: string; slices: Slice[]; fareConditions: string };
        price: PriceBreakdownData;
        passengers: {
            name: string;
            type: string;
            passport: string | null;
            ticketId: number | null;
            ticketNumber: string | null;
        }[];
        refunds: { reference: string; status: string }[];
    };
    can: {
        issue: boolean;
        cancel: boolean;
        refund: boolean;
        reconcile: boolean;
        print: boolean;
    };
};

export default function ShowBooking({ booking, can }: Props) {
    const base = `/bookings/${booking.id}`;
    const action = (
        label: string,
        url: string,
        extra: Partial<ActionDef> = {},
    ): ActionDef => ({
        label,
        url,
        method: 'post',
        variant: 'outline',
        confirm: null,
        fields: [],
        ...extra,
    });
    const ticketed = booking.status === 'ticketed';

    return (
        <>
            <Head title={booking.reference} />
            <PageHeader
                title={booking.reference}
                status={booking.status}
                description={`${booking.offer.airlineName} · PNR ${booking.pnr ?? 'not assigned'}`}
            >
                {can.issue && (
                    <ActionButton
                        action={action('Issue tickets', `${base}/issue`, {
                            variant: 'default',
                            confirm:
                                'Issue tickets now and take payment from the held funds?',
                        })}
                    />
                )}
                {can.cancel && (
                    <ActionButton
                        action={action('Cancel reservation', `${base}/cancel`, {
                            variant: 'destructive',
                            confirm:
                                'Cancel this reservation and release the held funds?',
                        })}
                    />
                )}
                {can.refund && (
                    <ActionButton
                        action={action('Request refund', `${base}/refund`, {
                            fields: [
                                {
                                    name: 'reason',
                                    label: 'Reason',
                                    type: 'textarea',
                                    required: true,
                                },
                            ],
                        })}
                    />
                )}
                {can.reconcile && (
                    <ActionButton
                        action={action(
                            'Reconcile with supplier',
                            `/admin/bookings/${booking.id}/reconcile`,
                            {
                                variant: 'default',
                                confirm:
                                    'Ask the supplier for the real status of this booking?',
                            },
                        )}
                    />
                )}
                {ticketed && can.print && (
                    <ActionButton
                        action={action('Email ticket', `${base}/email`, {
                            confirm: `Send the itinerary to ${booking.contactEmail}?`,
                        })}
                    />
                )}
                <Button variant="outline" onClick={() => window.print()}>
                    <Printer /> Print
                </Button>
            </PageHeader>

            {booking.isDemo && (
                <ErrorState message="DEMONSTRATION BOOKING. This is not a real airline reservation or ticket." />
            )}
            {booking.status === 'reserved' && (
                <ErrorState message="This is a reservation only. No ticket has been issued yet." />
            )}
            {booking.status === 'reconciliation' && (
                <ErrorState message="The supplier result is unknown. Funds stay held. Do not book this trip again until it is reconciled." />
            )}
            {booking.failureReason && (
                <ErrorState message={booking.failureReason} />
            )}

            <div className="grid items-start gap-4 lg:grid-cols-[1fr_22rem]">
                <div className="space-y-4">
                    <Card className="p-5">
                        <h2 className="mb-3 text-sm font-semibold">
                            Itinerary
                        </h2>
                        <Itinerary slices={booking.offer.slices} />
                    </Card>
                    <Card className="p-5">
                        <h2 className="mb-2 text-sm font-semibold">
                            Passengers and tickets
                        </h2>
                        <ul className="divide-y divide-line text-sm">
                            {booking.passengers.map((p, i) => (
                                <li
                                    key={i}
                                    className="flex flex-wrap items-center justify-between gap-2 py-2.5"
                                >
                                    <span>
                                        <span className="font-medium">
                                            {p.name}
                                        </span>
                                        <span className="block text-xs text-soft">
                                            {humanize(p.type)} · passport{' '}
                                            {p.passport ?? '—'}
                                        </span>
                                    </span>
                                    {p.ticketId ? (
                                        <span className="flex items-center gap-2">
                                            <span className="font-mono text-xs">
                                                {p.ticketNumber}
                                            </span>
                                            {can.print && (
                                                <Link
                                                    href={`/tickets/${p.ticketId}`}
                                                    className={buttonClasses(
                                                        'outline',
                                                        'sm',
                                                    )}
                                                >
                                                    <Mail /> Open ticket
                                                </Link>
                                            )}
                                        </span>
                                    ) : (
                                        <span className="text-xs text-soft">
                                            No ticket
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </Card>
                </div>
                <div className="space-y-4">
                    <Card className="p-5">
                        <h2 className="mb-3 text-sm font-semibold">
                            Payment summary
                        </h2>
                        <PriceBreakdown price={booking.price} />
                    </Card>
                    <Card className="space-y-1 p-5 text-sm">
                        <p>
                            <span className="text-soft">Agency:</span>{' '}
                            {booking.agency}
                        </p>
                        <p>
                            <span className="text-soft">Booked by:</span>{' '}
                            {booking.createdBy}
                        </p>
                        <p>
                            <span className="text-soft">Created:</span>{' '}
                            {booking.createdAt}
                        </p>
                        <p className="break-all">
                            <span className="text-soft">Contact:</span>{' '}
                            {booking.contactEmail} · {booking.contactPhone}
                        </p>
                        {booking.refunds.map((r) => (
                            <p
                                key={r.reference}
                                className="flex items-center gap-2"
                            >
                                <span className="text-soft">
                                    Refund {r.reference}
                                </span>{' '}
                                <StatusBadge status={r.status} />
                            </p>
                        ))}
                    </Card>
                </div>
            </div>
        </>
    );
}
