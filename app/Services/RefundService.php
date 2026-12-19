<?php

namespace App\Services;

use App\DTOs\BookingResult;
use App\Enums\BookingStatus;
use App\Exceptions\BusinessException;
use App\Integrations\FlightProviders\ProviderRegistry;
use App\Models\Booking;
use App\Models\Refund;
use App\Models\User;
use App\Support\Money;
use App\Support\Reference;
use Illuminate\Support\Facades\DB;

/**
 * Agencies request; only the platform owner approves.
 *
 * Refund flow: an agency asks for a refund of a ticketed booking -> an admin approves it with the
 * amount the airline returns and our cancellation fee -> the supplier is asked -> the money is
 * credited to the agency wallet (through WalletService) and the booking becomes Refunded.
 */
class RefundService
{
    /**
     * @param  ProviderRegistry  $providers  finds the supplier connector for a booking
     * @param  TicketingService  $ticketing  used for its safe supplier-call wrapper
     * @param  WalletService  $wallets  credits the refund to the wallet
     * @param  Notifier  $notifier  tells admins / agency about the outcome
     */
    public function __construct(
        private ProviderRegistry $providers,
        private TicketingService $ticketing,
        private WalletService $wallets,
        private Notifier $notifier,
    ) {}

    /**
     * An agency user asks for a refund. No money moves yet.
     *
     * Throws a BusinessException if the booking is not ticketed or already has an open refund.
     *
     * @param  Booking  $booking  the ticketed booking to refund
     * @param  User  $user  the user asking
     * @param  string  $reason  why the refund is wanted
     * @return Refund the new refund request (status requested)
     */
    public function request(Booking $booking, User $user, string $reason): Refund
    {
        // Checks and insert are in one transaction so two clicks cannot create two refunds.
        $refund = DB::transaction(function () use ($booking, $user, $reason) {
            // Lock the booking row: a second request waits here and then sees the first refund.
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            // Only paid-for tickets can be refunded.
            if ($locked->status !== BookingStatus::Ticketed) {
                throw new BusinessException('Only ticketed bookings can be refunded.');
            }

            // One active refund at a time per booking.
            if ($locked->refunds()->whereIn('status', ['requested', 'processing', 'approved'])->exists()) {
                throw new BusinessException('A refund for this booking already exists.');
            }

            // Amounts stay empty until an admin decides them in approve().
            return $locked->refunds()->create([
                'reference' => Reference::make('RFD'),
                'agency_id' => $locked->agency_id,
                'requested_by' => $user->id,
                'reason' => $reason,
                'currency' => $locked->currency,
            ]);
        });

        // After commit: audit trail and alert the admins who must review it.
        AuditLogger::log('refund.requested', $refund->reference);
        $this->notifier->admins('Refund requested', "{$refund->reference} for {$booking->reference}.", '/refunds');

        return $refund;
    }

    /**
     * Admin approves a refund request: ask the supplier, then credit the wallet if it agrees.
     *
     * $supplierRefund is what the airline returns; $fee is retained by the platform.
     * Both are integers in minor units. Throws a BusinessException when amounts are invalid, the
     * supplier cannot refund, the refund is already being handled, or the supplier refuses/is unsure.
     *
     * @param  Refund  $refund  the refund request (must be in status requested)
     * @param  User  $admin  the admin approving it
     * @param  int  $supplierRefund  minor units the supplier returns
     * @param  int  $fee  minor units our platform keeps as cancellation fee
     */
    public function approve(Refund $refund, User $admin, int $supplierRefund, int $fee): void
    {
        $booking = $refund->booking;

        // Sanity check on the money: the refund must be positive and not more than the supplier was paid,
        // and the fee must be smaller than the refund so the agency receives something.
        if ($supplierRefund <= 0 || $supplierRefund > $booking->supplierTotal() || $fee < 0 || $fee >= $supplierRefund) {
            throw new BusinessException('The refund may be at most '.Money::format($booking->supplierTotal(), $booking->currency).' and the fee must be smaller than the refund.');
        }

        $provider = $this->providers->for($booking->supplier_code);

        // The supplier must support refunds through the platform.
        if (! $provider->supports('refund')) {
            throw new BusinessException('This supplier does not support refunds through the platform.');
        }

        // Claim the request so it can only be sent to the supplier once: one UPDATE that only works
        // while the status is still 'requested' (status change requested -> processing).
        if (Refund::whereKey($refund->id)->where('status', 'requested')->update(['status' => 'processing']) !== 1) {
            throw new BusinessException('This refund is already being handled.');
        }

        // The claim bypassed the model, so reload it or later updates would be skipped.
        $refund->refresh();

        // Ask the supplier for the refund (outside any database transaction, as it can be slow).
        $result = $this->ticketing->call(fn () => $provider->requestRefund((string) $booking->pnr, $booking->supplier_reference));

        // Supplier refused: put the request back to 'requested' so it can be retried or rejected.
        if ($result->status === BookingResult::FAILED) {
            $refund->update(['status' => 'requested', 'review_note' => $result->message]);
            throw new BusinessException('The supplier refused the refund: '.$result->message);
        }

        // Unknown answer: leave it in 'processing' (so it cannot be sent twice) and save the amounts so a
        // person can finish it with settle() after checking with the supplier.
        if ($result->status === BookingResult::UNCERTAIN) {
            $refund->update(['review_note' => 'Supplier result unknown. Confirm with the supplier before doing anything else.', 'supplier_refund_minor' => $supplierRefund, 'cancellation_fee_minor' => $fee]);
            throw new BusinessException('The supplier result is unknown. The refund stays in processing.');
        }

        // Any other (successful) answer: credit the wallet and close the refund.
        $this->settle($refund->refresh(), $admin, $supplierRefund, $fee);
    }

    /**
     * Credit the wallet. Also used after manually confirming a "processing" refund.
     *
     * Throws a BusinessException if the refund is not in processing status or the amounts are invalid.
     *
     * @param  Refund  $refund  the refund in processing status
     * @param  User  $admin  the admin who decided
     * @param  int  $supplierRefund  minor units the supplier returned
     * @param  int  $fee  minor units kept by the platform as cancellation fee
     */
    public function settle(Refund $refund, User $admin, int $supplierRefund, int $fee): void
    {
        // Everything below succeeds together or not at all.
        DB::transaction(function () use ($refund, $admin, $supplierRefund, $fee) {
            // Lock the refund and its booking so nobody can change them while we settle.
            $locked = Refund::whereKey($refund->id)->lockForUpdate()->firstOrFail();
            $booking = Booking::whereKey($locked->booking_id)->lockForUpdate()->firstOrFail();

            // Must still be 'processing' (blocks double settling) and the amounts must be sensible.
            if ($locked->status !== 'processing' || $fee < 0 || $fee >= $supplierRefund || $supplierRefund > $booking->supplierTotal()) {
                throw new BusinessException('This refund cannot be settled.');
            }

            // Status change: processing -> approved, saving the final amounts and who approved.
            $locked->update(['status' => 'approved', 'supplier_refund_minor' => $supplierRefund, 'cancellation_fee_minor' => $fee, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            // Put the money in the wallet (the idempotency key "refund:<id>" prevents a second credit).
            $this->wallets->refund($locked, $booking);
            // Mark all tickets and then the booking itself as refunded.
            $booking->tickets()->update(['status' => 'refunded']);
            $booking->update(['status' => BookingStatus::Refunded]);
        });

        // After commit: audit trail and notify the agency.
        AuditLogger::log('refund.approved', $refund->reference, ['supplier_refund' => $supplierRefund, 'fee' => $fee], $refund->agency_id);
        $this->notifier->agency($refund->agency_id, 'Refund approved', "{$refund->reference} was credited to your wallet.", '/wallet');
    }

    /**
     * Admin rejects a refund request. No money moves.
     *
     * Only possible while the request is still in 'requested' status.
     *
     * @param  Refund  $refund  the refund request
     * @param  User  $admin  the admin rejecting it
     * @param  string  $note  explanation shown to the agency
     */
    public function reject(Refund $refund, User $admin, string $note): void
    {
        // One UPDATE that only matches a 'requested' refund, so it cannot clash with approve().
        $changed = Refund::whereKey($refund->id)->where('status', 'requested')
            ->update(['status' => 'rejected', 'review_note' => $note, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);

        // 0 rows changed = it was already approved, rejected or being processed.
        if ($changed !== 1) {
            throw new BusinessException('This refund is already being handled.');
        }

        // Audit trail and tell the agency.
        AuditLogger::log('refund.rejected', $refund->reference, ['note' => $note], $refund->agency_id);
        $this->notifier->agency($refund->agency_id, 'Refund rejected', "{$refund->reference}: {$note}", '/refunds');
    }
}
