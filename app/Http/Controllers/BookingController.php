<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\Permission;
use App\Http\Requests\StoreBookingRequest;
use App\Models\Agency;
use App\Models\Booking;
use App\Models\Ticket;
use App\Notifications\TicketEmail;
use App\Services\BookingService;
use App\Services\TicketingService;
use App\Support\Ui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

/** Shared by agencies and the owner. BelongsToAgency limits what agencies can see. */
class BookingController extends Controller
{
    public function index(Request $request): Response
    {
        $isAdmin = $request->user()->isSuperAdmin();
        $query = Booking::with('agency:id,name')->latest('id');
        Ui::search($query, $request->query('search'), ['reference', 'pnr']);

        $query->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('airline'), fn ($q, $v) => $q->where('airline_code', strtoupper($v)))
            ->when($request->query('travel_date'), fn ($q, $v) => $q->whereDate('departure_at', $v))
            ->when($isAdmin ? $request->query('agency') : null, fn ($q, $v) => $q->where('agency_id', $v))
            ->when($request->query('passenger'), fn ($q, $v) => $q->whereHas('passengers', fn ($p) => Ui::search($p, $v, ['first_name', 'last_name'])))
            ->when($request->query('ticket'), fn ($q, $v) => $q->whereHas('tickets', fn ($t) => $t->where('ticket_number', $v)));

        return Inertia::render('shared/list', [
            'title' => $isAdmin ? 'Bookings' : 'My Bookings',
            'description' => 'A reservation is not a ticket until its status is "ticketed".',
            'columns' => [
                Ui::column('reference', 'Reference'),
                ...($isAdmin ? [Ui::column('agency', 'Agency')] : []),
                Ui::column('route', 'Route'), Ui::column('airline', 'Airline'), Ui::column('travel', 'Travel date', 'date'),
                Ui::column('pnr', 'PNR'), Ui::column('total', 'Total', 'money'), Ui::column('status', 'Status', 'status'),
            ],
            'rows' => Ui::paginate($query, fn (Booking $b) => [
                'id' => $b->id,
                'href' => "/bookings/{$b->id}",
                'cells' => [
                    'reference' => $b->reference, 'agency' => $b->agency->name, 'route' => "{$b->origin} → {$b->destination}",
                    'airline' => $b->airline_name, 'travel' => $b->departure_at->toDateString(), 'pnr' => $b->pnr,
                    'total' => Ui::money($b->total_minor, $b->currency), 'status' => $b->status->value,
                ],
            ]),
            'filters' => [
                Ui::field('search', 'Reference or PNR'), Ui::field('passenger', 'Passenger name'), Ui::field('ticket', 'Ticket number'),
                Ui::field('airline', 'Airline code'), Ui::field('travel_date', 'Travel date', 'date'),
                Ui::field('status', 'Status', 'select', ['options' => Ui::choices(...array_column(BookingStatus::cases(), 'value'))]),
                ...($isAdmin ? [Ui::field('agency', 'Agency', 'select', ['options' => Ui::options(Agency::orderBy('name')->pluck('name', 'id')->all())])] : []),
            ],
            'values' => $request->query(),
        ]);
    }

    public function show(Request $request, Booking $booking): Response
    {
        $user = $request->user();
        $agencyUser = $user->agency_id !== null;
        $booking->load(['passengers.ticket', 'agency:id,name', 'creator:id,name', 'refunds']);

        return Inertia::render('bookings/show', [
            'booking' => [
                'id' => $booking->id, 'reference' => $booking->reference, 'status' => $booking->status->value, 'pnr' => $booking->pnr,
                'agency' => $booking->agency->name, 'createdBy' => $booking->creator->name, 'createdAt' => $booking->created_at->toDateTimeString(),
                'contactEmail' => $booking->contact_email, 'contactPhone' => $booking->contact_phone, 'failureReason' => $booking->failure_reason,
                'isDemo' => $booking->is_demo, 'offer' => $booking->offer,
                'price' => [
                    'currency' => $booking->currency, 'fare' => $booking->fare_minor, 'taxes' => $booking->taxes_minor,
                    'supplierFees' => $booking->supplier_fees_minor, 'serviceFee' => $booking->service_fee_minor, 'total' => $booking->total_minor,
                ],
                'passengers' => $booking->passengers->map(fn ($p) => [
                    'name' => "{$p->title} {$p->first_name} {$p->last_name}", 'type' => $p->type,
                    'passport' => $p->maskedPassport(),
                    'ticketId' => $p->ticket?->id, 'ticketNumber' => $p->ticket?->ticket_number,
                ]),
                'refunds' => $booking->refunds->map(fn ($r) => ['reference' => $r->reference, 'status' => $r->status]),
            ],
            'can' => [
                'issue' => $agencyUser && $booking->status === BookingStatus::Reserved && $user->can(Permission::IssueTickets->value),
                'cancel' => $agencyUser && $booking->status === BookingStatus::Reserved && $user->can(Permission::CreateBookings->value),
                'refund' => $agencyUser && $booking->status === BookingStatus::Ticketed && $user->can(Permission::RequestRefunds->value)
                    && $booking->refunds->whereIn('status', ['requested', 'processing'])->isEmpty(),
                'reconcile' => $user->isSuperAdmin() && in_array($booking->status, [BookingStatus::Reconciliation, BookingStatus::Pending, BookingStatus::Ticketing], true),
                'print' => $user->can(Permission::PrintTickets->value),
            ],
        ]);
    }

    public function store(StoreBookingRequest $request, BookingService $bookings): RedirectResponse
    {
        $booking = $bookings->book($request->user(), $request->validated());
        $type = in_array($booking->status, [BookingStatus::Failed, BookingStatus::Reconciliation], true) ? 'error' : 'success';
        Inertia::flash('toast', ['type' => $type, 'message' => "Booking {$booking->reference}: {$booking->status->value}."]);

        return to_route('bookings.show', $booking);
    }

    public function issue(Booking $booking, TicketingService $ticketing): RedirectResponse
    {
        $ticketing->issue($booking);

        return back();
    }

    public function cancel(Booking $booking, TicketingService $ticketing): RedirectResponse
    {
        $ticketing->cancel($booking);

        return back();
    }

    public function reconcile(Booking $booking, TicketingService $ticketing): RedirectResponse
    {
        $ticketing->reconcile($booking);

        return back();
    }

    public function email(Booking $booking): RedirectResponse
    {
        abort_unless($booking->status === BookingStatus::Ticketed, 422);
        Notification::route('mail', $booking->contact_email)->notify(new TicketEmail($booking));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Itinerary sent to {$booking->contact_email}."]);

        return back();
    }

    public function tickets(Request $request): Response
    {
        $query = Ticket::with(['booking', 'passenger', 'agency:id,name'])->latest('id');
        Ui::search($query, $request->query('search'), ['ticket_number']);
        $query->when($request->query('status'), fn ($q, $v) => $q->where('status', $v));

        return Inertia::render('shared/list', [
            'title' => $request->user()->isSuperAdmin() ? 'Issued Tickets' : 'My Tickets',
            'description' => 'Tickets marked DEMO are simulations and cannot be used for travel.',
            'columns' => [
                Ui::column('number', 'Ticket number'), Ui::column('passenger', 'Passenger'), Ui::column('booking', 'Booking'),
                Ui::column('agency', 'Agency'), Ui::column('issued', 'Issued', 'date'), Ui::column('status', 'Status', 'status'),
            ],
            'rows' => Ui::paginate($query, fn (Ticket $t) => [
                'id' => $t->id,
                'href' => "/tickets/{$t->id}",
                'cells' => [
                    'number' => $t->ticket_number, 'passenger' => "{$t->passenger->first_name} {$t->passenger->last_name}",
                    'booking' => $t->booking->reference, 'agency' => $t->agency->name, 'issued' => $t->issued_at->toDateString(), 'status' => $t->status,
                ],
            ]),
            'filters' => [Ui::field('search', 'Ticket number'), Ui::field('status', 'Status', 'select', ['options' => Ui::choices('issued', 'refunded')])],
            'values' => $request->query(),
        ]);
    }

    /** Printable document ("Save as PDF" from the browser's print dialog). */
    public function ticket(Ticket $ticket): Response
    {
        $ticket->load(['booking', 'passenger', 'agency']);

        return Inertia::render('bookings/ticket', [
            'ticket' => [
                'number' => $ticket->ticket_number, 'status' => $ticket->status, 'isDemo' => $ticket->is_demo,
                'issuedAt' => $ticket->issued_at->toDateTimeString(),
                'passenger' => "{$ticket->passenger->title} {$ticket->passenger->first_name} {$ticket->passenger->last_name}",
                'agency' => $ticket->agency->name,
                'bookingId' => $ticket->booking_id, 'reference' => $ticket->booking->reference, 'pnr' => $ticket->booking->pnr,
                'offer' => $ticket->booking->offer,
            ],
        ]);
    }
}
