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

/**
 * Everything that happens to a booking after it has been created.
 *
 * Talks to the supplier to issue tickets, cancel or check status, and turns the answer into
 * a final booking state. This is where held wallet money is either captured (ticket issued)
 * or released (definite failure), always through WalletService. When the supplier's answer is
 * unclear the booking goes to "reconciliation" and the money stays held until a person checks.
 */
class TicketingService
{
    /**
     * @param  ProviderRegistry  $providers  finds the supplier connector for a booking
     * @param  WalletService  $wallets  captures or releases the held money
     * @param  Notifier  $notifier  tells agencies/admins about the outcome
     */
    public function __construct(private ProviderRegistry $providers, private WalletService $wallets, private Notifier $notifier) {}

    /**
     * Ask the supplier to issue the tickets for a reserved booking.
     *
     * Throws a BusinessException if the supplier cannot ticket or the booking is not Reserved.
     *
     * @param  Booking  $booking  a booking in Reserved status
     * @return Booking the booking after it became Ticketed, Failed or Reconciliation
     */
    public function issue(Booking $booking): Booking
    {
        // Find the supplier connector for this booking.
        $provider = $this->providers->for($booking->supplier_code);

        // Some suppliers cannot issue tickets through us; stop before changing anything.
        if (! $provider->supports('ticket')) {
            throw new BusinessException('This supplier cannot issue tickets through the platform.');
        }

        // Atomic "claim": only ONE request can move reserved -> ticketing.
        $this->claim($booking, BookingStatus::Reserved, BookingStatus::Ticketing);

        // Supplier call, deliberately outside any database transaction so no lock is held while waiting.
        $result = $this->call(fn () => $provider->issueTicket($this->requestFor($booking), (string) $booking->pnr));

        // Decide what to do from the supplier's answer: success -> take payment, refusal -> release the
        // money, anything else -> unknown, so keep the money held.
        return match ($result->status) {
            BookingResult::TICKETED => $this->confirm($booking, $result),
            BookingResult::FAILED => $this->fail($booking, $result->message ?? 'Ticket issuance failed.'),
            default => $this->uncertain($booking, $result->message, $result),
        };
    }

    /**
     * Cancel a reserved (not yet ticketed) booking with the supplier.
     *
     * On success the held money is released and the booking becomes Cancelled.
     *
     * @param  Booking  $booking  a booking in Reserved status
     * @return Booking the booking after it became Cancelled or Reconciliation
     */
    public function cancel(Booking $booking): Booking
    {
        $provider = $this->providers->for($booking->supplier_code);

        // Not every supplier allows cancelling through the platform.
        if (! $provider->supports('cancel')) {
            throw new BusinessException('This supplier does not support cancellation through the platform.');
        }

        // Claim the booking first (Reserved -> Ticketing used as "busy") so only one request can act on it.
        $this->claim($booking, BookingStatus::Reserved, BookingStatus::Ticketing);
        // Ask the supplier to cancel.
        $result = $this->call(fn () => $provider->cancelReservation((string) $booking->pnr, $booking->supplier_reference));

        // Confirmed cancelled: fail() releases the held money and sets the Cancelled status.
        if ($result->status === BookingResult::CANCELLED) {
            return $this->fail($booking, 'Cancelled by the agency.', BookingStatus::Cancelled);
        }

        // Any other answer is unclear, so keep the money held and send it for manual checking.
        return $this->uncertain($booking, $result->message);
    }

    /**
     * Ask the supplier what really happened to an unclear booking.
     *
     * Allowed for bookings in Reconciliation, or Pending/Ticketing ones that have not changed for
     * 5 minutes (probably stuck because a request died halfway).
     *
     * @param  Booking  $booking  the booking to check
     * @return Booking the booking after it was moved to the state the supplier reports
     */
    public function reconcile(Booking $booking): Booking
    {
        // "Stuck" = still in a temporary status and untouched for 5 minutes, so nobody is working on it.
        $stuck = in_array($booking->status, [BookingStatus::Pending, BookingStatus::Ticketing], true)
            && $booking->updated_at->lt(now()->subMinutes(5));

        // Do not let people poke at healthy bookings.
        if ($booking->status !== BookingStatus::Reconciliation && ! $stuck) {
            throw new BusinessException('This booking does not need reconciliation.');
        }

        $provider = $this->providers->for($booking->supplier_code);

        // The supplier must offer a "check status" call.
        if (! $provider->supports('status')) {
            throw new BusinessException('Check this booking directly with the supplier.');
        }

        // Ask the supplier for the real status, then leave an audit record of what it said.
        $result = $this->call(fn () => $provider->bookingStatus($this->requestFor($booking), $booking->pnr, $booking->supplier_reference));
        AuditLogger::log('booking.reconciled', $booking->reference, ['result' => $result->status], $booking->agency_id);

        // Ticketed -> take payment. Failed/cancelled -> release the money. Reserved -> back to Reserved
        // (a status change, no money moves). Still unclear -> leave the booking as it is.
        return match ($result->status) {
            BookingResult::TICKETED => $this->confirm($booking, $result),
            BookingResult::FAILED, BookingResult::CANCELLED => $this->fail($booking, $result->message ?? 'The supplier has no active booking.'),
            BookingResult::RESERVED => tap($booking)->update(['status' => BookingStatus::Reserved, 'pnr' => $result->pnr]),
            default => $booking,
        };
    }

    /**
     * Supplier confirmed the ticket: take payment and save ticket numbers together.
     *
     * Safe to call twice: if the booking is already Ticketed nothing happens the second time.
     *
     * @param  Booking  $booking  the booking that was ticketed
     * @param  BookingResult  $result  the supplier's answer, holding the ticket numbers
     * @return Booking the refreshed booking (Ticketed, or Reconciliation if the ticket list is wrong)
     */
    public function confirm(Booking $booking, BookingResult $result): Booking
    {
        // We need exactly one ticket number per passenger. If not, do not charge: have a person check.
        if (count($result->ticketNumbers) !== $booking->passengers()->count()) {
            return $this->uncertain($booking, 'The supplier returned an incomplete ticket list.', $result);
        }

        // Payment, tickets and the status change succeed or fail together.
        DB::transaction(function () use ($booking, $result) {
            // Lock the booking row and re-read it so two confirmations cannot both capture the money.
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            // Someone already confirmed it: do nothing (this makes the method idempotent).
            if ($locked->status === BookingStatus::Ticketed) {
                return;
            }

            // Turn the held money into the final payment (supplier payable + our service fee).
            $this->wallets->capture($locked);

            // Store one ticket per passenger. Both lists are ordered by id so they line up by position.
            foreach ($locked->passengers()->orderBy('id')->get() as $index => $passenger) {
                $locked->tickets()->create([
                    'booking_passenger_id' => $passenger->id,
                    'agency_id' => $locked->agency_id,
                    'ticket_number' => $result->ticketNumbers[$index],
                    'is_demo' => $locked->is_demo,
                    'issued_at' => now(),
                ]);
            }

            // Status change: -> Ticketed. Keep old PNR/supplier reference if the supplier sent none now.
            $locked->update(['status' => BookingStatus::Ticketed, 'pnr' => $result->pnr ?? $locked->pnr, 'supplier_reference' => $result->supplierReference ?? $locked->supplier_reference, 'ticketed_at' => now(), 'failure_reason' => null]);
        });

        // After commit: audit trail, notify the agency and return fresh data from the database.
        AuditLogger::log('booking.ticketed', $booking->reference, agencyId: $booking->agency_id);
        $this->notifier->agency($booking->agency_id, 'Ticket issued', "{$booking->reference} has been ticketed.", "/bookings/{$booking->id}");

        return $booking->refresh();
    }

    /**
     * Definite failure: release the held money.
     *
     * Also used for a successful cancellation (with the Cancelled status). Safe to call twice.
     *
     * @param  Booking  $booking  the booking that failed or was cancelled
     * @param  string  $reason  explanation stored on the booking and shown to the agency
     * @param  BookingStatus  $status  final status to set (Failed by default, Cancelled for cancellations)
     * @return Booking the refreshed booking
     */
    public function fail(Booking $booking, string $reason, BookingStatus $status = BookingStatus::Failed): Booking
    {
        // Releasing the money and changing the status must happen together.
        DB::transaction(function () use ($booking, $reason, $status) {
            // Lock and re-read the booking so it cannot be changed by another request meanwhile.
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            // Already in a final state: do nothing, so the money is never released twice or after payment.
            if (in_array($locked->status, [BookingStatus::Ticketed, BookingStatus::Failed, BookingStatus::Cancelled, BookingStatus::Refunded], true)) {
                return;
            }

            // Give the held money back to the agency's available balance.
            $this->wallets->release($locked);
            // Status change: -> Failed or Cancelled, remembering the reason.
            $locked->update(['status' => $status, 'failure_reason' => $reason]);
        });

        // After commit: audit trail and notification.
        AuditLogger::log("booking.{$status->value}", $booking->reference, ['reason' => $reason], $booking->agency_id);
        $this->notifier->agency($booking->agency_id, "Booking {$status->value}", "{$booking->reference}: {$reason} Held funds were released.", "/bookings/{$booking->id}");

        return $booking->refresh();
    }

    /**
     * Unknown outcome: keep funds held and do NOT retry.
     *
     * Retrying could create a second booking or ticket at the supplier, so a person must check.
     * No wallet money moves here.
     *
     * @param  Booking  $booking  the booking with an unclear result
     * @param  string|null  $reason  explanation to store
     * @param  BookingResult|null  $result  the supplier's partial answer, if any
     * @return Booking the booking in Reconciliation status
     */
    public function uncertain(Booking $booking, ?string $reason, ?BookingResult $result = null): Booking
    {
        // If the supplier already gave us an id (e.g. a Duffel order), keep it for reconciliation and refunds.
        // Status change: -> Reconciliation. array_filter drops null values so we never erase data we
        // already have (like an earlier PNR) with an empty one.
        $booking->update(array_filter([
            'status' => BookingStatus::Reconciliation,
            'failure_reason' => $reason,
            'supplier_reference' => $result?->supplierReference,
            'pnr' => $result?->pnr,
        ], fn ($value) => $value !== null));
        // Alert platform admins, who are the ones who must resolve it.
        AuditLogger::log('booking.reconciliation_required', $booking->reference, agencyId: $booking->agency_id);
        $this->notifier->admins('Booking needs reconciliation', "{$booking->reference}: supplier result is unknown.", "/bookings/{$booking->id}");

        return $booking;
    }

    /**
     * Run a supplier call and translate exceptions into a safe result.
     *
     * @param  Closure  $operation  a function that calls the supplier and returns a BookingResult
     * @return BookingResult the supplier's result, or a "failed"/"uncertain" result if it threw
     */
    public function call(Closure $operation): BookingResult
    {
        try {
            return $operation();
        } catch (ProviderRejectedException $exception) {
            // The supplier clearly said no: this is a definite failure.
            return BookingResult::failed($exception->getMessage());
        } catch (Throwable $exception) {
            // Timeout or crash: we do not know if the supplier acted, so report "uncertain", not "failed".
            report($exception);

            return BookingResult::uncertain('The supplier did not give a clear answer.');
        }
    }

    /**
     * Build the data package we send to a supplier for this booking.
     *
     * @param  Booking  $booking  the booking to describe
     * @return BookingRequest reference, saved offer, passengers (with passport numbers) and contact details
     */
    public function requestFor(Booking $booking): BookingRequest
    {
        // The offer is rebuilt from the snapshot saved at booking time. Passport numbers are normally
        // hidden on the model, so makeVisible() is needed to send them to the supplier.
        return new BookingRequest(
            $booking->reference,
            FlightOffer::fromArray($booking->offer),
            $booking->passengers()->orderBy('id')->get()->map(fn ($p) => $p->makeVisible('passport_number')->toArray())->all(),
            $booking->contact_email,
            $booking->contact_phone,
        );
    }

    /**
     * Atomically move a booking from one status to another ("claim" it).
     *
     * One single UPDATE ... WHERE status = from: if two requests race, only one updates a row.
     * Throws a BusinessException when the booking was not in the expected status.
     *
     * @param  Booking  $booking  the booking to claim
     * @param  BookingStatus  $from  the status it must currently have
     * @param  BookingStatus  $to  the status to set
     */
    private function claim(Booking $booking, BookingStatus $from, BookingStatus $to): void
    {
        // The row count tells us whether we won: 1 = we changed it, 0 = it was not in the $from status.
        $changed = Booking::whereKey($booking->id)->where('status', $from->value)->update(['status' => $to->value, 'updated_at' => now()]);

        // Someone else got there first (or the status was wrong).
        if ($changed !== 1) {
            throw new BusinessException('This booking cannot be changed right now. Refresh the page to see its status.');
        }

        // The update bypassed the model, so reload it to see the new status.
        $booking->refresh();
    }
}
