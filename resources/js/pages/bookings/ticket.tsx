import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { Itinerary } from '@/components/aet/flight';
import { Logo, StatusBadge } from '@/components/aet/ui';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import type { Slice } from '@/types';

// Data from Laravel for one issued ticket. `isDemo` is true for test tickets that are not real.
// `slices` are the flight legs (outbound / return).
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

/**
 * Printable e-ticket page. Read-only: it has no actions that change data.
 * "Print" uses the browser print dialog, and the buttons are hidden when printing (no-print class).
 */
export default function Ticket({ ticket }: Props) {
    // Label / value pairs shown in the grid below. A missing PNR shows a dash.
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
            {/* Sets the browser tab title to the ticket number. */}
            <Head title={`Ticket ${ticket.number}`} />
            {/* Top bar: back link to the booking page (GET /bookings/{id}) and the print button. */}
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
            {/* The ticket sheet. */}
            <Card className="relative mx-auto max-w-3xl overflow-hidden p-8">
                {/* Warning banner and big "DEMO" watermark, only shown when the ticket is a demo ticket. */}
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
                {/* Logo and ticket status badge. */}
                <header className="flex items-center justify-between border-b border-line pb-4">
                    <Logo />
                    <StatusBadge status={ticket.status} />
                </header>
                {/* Details grid built from `rows` above. */}
                <dl className="my-5 grid grid-cols-2 gap-4 text-sm">
                    {rows.map(([label, value]) => (
                        <div key={label}>
                            <dt className="text-xs text-soft">{label}</dt>
                            <dd className="font-semibold break-all">{value}</dd>
                        </div>
                    ))}
                </dl>
                {/* Flight details for each slice (airports, times, flight numbers). */}
                <div className="border-t border-line pt-4">
                    <Itinerary slices={ticket.offer.slices} />
                </div>
                {/* Fare conditions text from the offer. */}
                <p className="mt-5 text-xs text-soft">
                    {ticket.offer.fareConditions} Times are local.
                </p>
            </Card>
        </>
    );
}
