import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { Itinerary } from '@/components/aet/flight';
import { Logo, StatusBadge } from '@/components/aet/ui';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import type { Slice } from '@/types';

type Props = {
    ticket: {
        number: string;
        status: string;
        isDemo: boolean;
        issuedAt: string;
        passenger: string;
        agency: string;
        bookingId: number;
        reference: string;
        pnr: string | null;
        offer: {
            airlineName: string;
            baggage: string;
            fareConditions: string;
            slices: Slice[];
        };
    };
};

export default function Ticket({ ticket }: Props) {
    const rows = [
        ['Passenger', ticket.passenger],
        ['Ticket number', ticket.number],
        ['Airline PNR', ticket.pnr ?? '—'],
        ['Booking reference', ticket.reference],
        ['Airline', ticket.offer.airlineName],
        ['Baggage', ticket.offer.baggage],
        ['Issued by', ticket.agency],
        ['Issued at', ticket.issuedAt],
    ];

    return (
        <>
            <Head title={`Ticket ${ticket.number}`} />
            <div className="no-print flex justify-between">
                <Link
                    href={`/bookings/${ticket.bookingId}`}
                    className={buttonClasses('ghost')}
                >
                    <ArrowLeft /> Back to booking
                </Link>
                <Button onClick={() => window.print()}>
                    <Printer /> Print or save as PDF
                </Button>
            </div>
            <Card className="relative mx-auto max-w-3xl overflow-hidden p-8">
                {ticket.isDemo && (
                    <>
                        <p className="mb-4 rounded-lg border-2 border-dashed border-red-500 p-3 text-center font-bold text-red-600">
                            DEMONSTRATION ONLY: NOT A VALID AIRLINE TICKET
                        </p>
                        <span
                            aria-hidden
                            className="pointer-events-none absolute inset-0 grid -rotate-30 place-items-center text-8xl font-black text-red-500/10"
                        >
                            DEMO
                        </span>
                    </>
                )}
                <header className="flex items-center justify-between border-b border-line pb-4">
                    <Logo />
                    <StatusBadge status={ticket.status} />
                </header>
                <dl className="my-5 grid grid-cols-2 gap-4 text-sm">
                    {rows.map(([label, value]) => (
                        <div key={label}>
                            <dt className="text-xs text-soft">{label}</dt>
                            <dd className="font-semibold break-all">{value}</dd>
                        </div>
                    ))}
                </dl>
                <div className="border-t border-line pt-4">
                    <Itinerary slices={ticket.offer.slices} />
                </div>
                <p className="mt-5 text-xs text-soft">
                    {ticket.offer.fareConditions} Times are local.
                </p>
            </Card>
        </>
    );
}
