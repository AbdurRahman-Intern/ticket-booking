<?php

namespace App\Services;

use App\DTOs\BookingRequest;
use App\DTOs\BookingResult;
use App\DTOs\FlightOffer;
use App\Enums\BookingStatus;
use App\Exceptions\BusinessException;
use App\Exceptions\ProviderRejectedException;
use App\Integrations\FlightProviders\ProviderRegistry;
use App\Models\Booking;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Everything that happens to a booking after it has been created. */
class TicketingService
{
    public function __construct(private ProviderRegistry $providers, private WalletService $wallets, private Notifier $notifier) {}

    public function issue(Booking $booking): Booking
    {
        $provider = $this->providers->for($booking->supplier_code);

        if (! $provider->supports('ticket')) {
            throw new BusinessException('This supplier cannot issue tickets through the platform.');
        }

        // Atomic "claim": only ONE request can move reserved -> ticketing.
        $this->claim($booking, BookingStatus::Reserved, BookingStatus::Ticketing);

        $result = $this->call(fn () => $provider->issueTicket($this->requestFor($booking), (string) $booking->pnr));

        return match ($result->status) {
            BookingResult::TICKETED => $this->confirm($booking, $result),
            BookingResult::FAILED => $this->fail($booking, $result->message ?? 'Ticket issuance failed.'),
            default => $this->uncertain($booking, $result->message, $result),
        };
    }

    public function cancel(Booking $booking): Booking
    {
        $provider = $this->providers->for($booking->supplier_code);

        if (! $provider->supports('cancel')) {
            throw new BusinessException('This supplier does not support cancellation through the platform.');
        }

        $this->claim($booking, BookingStatus::Reserved, BookingStatus::Ticketing);
        $result = $this->call(fn () => $provider->cancelReservation((string) $booking->pnr, $booking->supplier_reference));

        if ($result->status === BookingResult::CANCELLED) {
            return $this->fail($booking, 'Cancelled by the agency.', BookingStatus::Cancelled);
        }

        return $this->uncertain($booking, $result->message);
    }

    /** Ask the supplier what really happened to an unclear booking. */
    public function reconcile(Booking $booking): Booking
    {
        $stuck = in_array($booking->status, [BookingStatus::Pending, BookingStatus::Ticketing], true)
            && $booking->updated_at->lt(now()->subMinutes(5));

        if ($booking->status !== BookingStatus::Reconciliation && ! $stuck) {
            throw new BusinessException('This booking does not need reconciliation.');
        }

        $provider = $this->providers->for($booking->supplier_code);

        if (! $provider->supports('status')) {
            throw new BusinessException('Check this booking directly with the supplier.');
        }

        $result = $this->call(fn () => $provider->bookingStatus($this->requestFor($booking), $booking->pnr, $booking->supplier_reference));
        AuditLogger::log('booking.reconciled', $booking->reference, ['result' => $result->status], $booking->agency_id);

        return match ($result->status) {
            BookingResult::TICKETED => $this->confirm($booking, $result),
            BookingResult::FAILED, BookingResult::CANCELLED => $this->fail($booking, $result->message ?? 'The supplier has no active booking.'),
            BookingResult::RESERVED => tap($booking)->update(['status' => BookingStatus::Reserved, 'pnr' => $result->pnr]),
            default => $booking,
        };
    }

    /** Supplier confirmed the ticket: take payment and save ticket numbers together. */
    public function confirm(Booking $booking, BookingResult $result): Booking
    {
        if (count($result->ticketNumbers) !== $booking->passengers()->count()) {
            return $this->uncertain($booking, 'The supplier returned an incomplete ticket list.', $result);
        }

        DB::transaction(function () use ($booking, $result) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === BookingStatus::Ticketed) {
                return;
            }

            $this->wallets->capture($locked);

            foreach ($locked->passengers()->orderBy('id')->get() as $index => $passenger) {
                $locked->tickets()->create([
                    'booking_passenger_id' => $passenger->id,
                    'agency_id' => $locked->agency_id,
                    'ticket_number' => $result->ticketNumbers[$index],
                    'is_demo' => $locked->is_demo,
                    'issued_at' => now(),
                ]);
            }

            $locked->update(['status' => BookingStatus::Ticketed, 'pnr' => $result->pnr ?? $locked->pnr, 'supplier_reference' => $result->supplierReference ?? $locked->supplier_reference, 'ticketed_at' => now(), 'failure_reason' => null]);
        });

        AuditLogger::log('booking.ticketed', $booking->reference, agencyId: $booking->agency_id);
        $this->notifier->agency($booking->agency_id, 'Ticket issued', "{$booking->reference} has been ticketed.", "/bookings/{$booking->id}");

        return $booking->refresh();
    }

    /** Definite failure: release the held money. */
    public function fail(Booking $booking, string $reason, BookingStatus $status = BookingStatus::Failed): Booking
    {
        DB::transaction(function () use ($booking, $reason, $status) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, [BookingStatus::Ticketed, BookingStatus::Failed, BookingStatus::Cancelled, BookingStatus::Refunded], true)) {
                return;
            }

            $this->wallets->release($locked);
            $locked->update(['status' => $status, 'failure_reason' => $reason]);
        });

        AuditLogger::log("booking.{$status->value}", $booking->reference, ['reason' => $reason], $booking->agency_id);
        $this->notifier->agency($booking->agency_id, "Booking {$status->value}", "{$booking->reference}: {$reason} Held funds were released.", "/bookings/{$booking->id}");

        return $booking->refresh();
    }

    /** Unknown outcome: keep funds held and do NOT retry. */
    public function uncertain(Booking $booking, ?string $reason, ?BookingResult $result = null): Booking
    {
        // If the supplier already gave us an id (e.g. a Duffel order), keep it for reconciliation and refunds.
        $booking->update(array_filter([
            'status' => BookingStatus::Reconciliation,
            'failure_reason' => $reason,
            'supplier_reference' => $result?->supplierReference,
            'pnr' => $result?->pnr,
        ], fn ($value) => $value !== null));
        AuditLogger::log('booking.reconciliation_required', $booking->reference, agencyId: $booking->agency_id);
        $this->notifier->admins('Booking needs reconciliation', "{$booking->reference}: supplier result is unknown.", "/bookings/{$booking->id}");

        return $booking;
    }

    /** Run a supplier call and translate exceptions into a safe result. */
    public function call(Closure $operation): BookingResult
    {
        try {
            return $operation();
        } catch (ProviderRejectedException $exception) {
            return BookingResult::failed($exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return BookingResult::uncertain('The supplier did not give a clear answer.');
        }
    }

    public function requestFor(Booking $booking): BookingRequest
    {
        return new BookingRequest(
            $booking->reference,
            FlightOffer::fromArray($booking->offer),
            $booking->passengers()->orderBy('id')->get()->map(fn ($p) => $p->makeVisible('passport_number')->toArray())->all(),
            $booking->contact_email,
            $booking->contact_phone,
        );
    }

    private function claim(Booking $booking, BookingStatus $from, BookingStatus $to): void
    {
        $changed = Booking::whereKey($booking->id)->where('status', $from->value)->update(['status' => $to->value, 'updated_at' => now()]);

        if ($changed !== 1) {
            throw new BusinessException('This booking cannot be changed right now. Refresh the page to see its status.');
        }

        $booking->refresh();
    }
}
