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

/** Agencies request; only the platform owner approves. */
class RefundService
{
    public function __construct(
        private ProviderRegistry $providers,
        private TicketingService $ticketing,
        private WalletService $wallets,
        private Notifier $notifier,
    ) {}

    public function request(Booking $booking, User $user, string $reason): Refund
    {
        $refund = DB::transaction(function () use ($booking, $user, $reason) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== BookingStatus::Ticketed) {
                throw new BusinessException('Only ticketed bookings can be refunded.');
            }

            if ($locked->refunds()->whereIn('status', ['requested', 'processing', 'approved'])->exists()) {
                throw new BusinessException('A refund for this booking already exists.');
            }

            return $locked->refunds()->create([
                'reference' => Reference::make('RFD'),
                'agency_id' => $locked->agency_id,
                'requested_by' => $user->id,
                'reason' => $reason,
                'currency' => $locked->currency,
            ]);
        });

        AuditLogger::log('refund.requested', $refund->reference);
        $this->notifier->admins('Refund requested', "{$refund->reference} for {$booking->reference}.", '/refunds');

        return $refund;
    }

    /** $supplierRefund is what the airline returns; $fee is retained by the platform. */
    public function approve(Refund $refund, User $admin, int $supplierRefund, int $fee): void
    {
        $booking = $refund->booking;

        if ($supplierRefund <= 0 || $supplierRefund > $booking->supplierTotal() || $fee < 0 || $fee >= $supplierRefund) {
            throw new BusinessException('The refund may be at most '.Money::format($booking->supplierTotal(), $booking->currency).' and the fee must be smaller than the refund.');
        }

        $provider = $this->providers->for($booking->supplier_code);

        if (! $provider->supports('refund')) {
            throw new BusinessException('This supplier does not support refunds through the platform.');
        }

        // Claim the request so it can only be sent to the supplier once.
        if (Refund::whereKey($refund->id)->where('status', 'requested')->update(['status' => 'processing']) !== 1) {
            throw new BusinessException('This refund is already being handled.');
        }

        // The claim bypassed the model, so reload it or later updates would be skipped.
        $refund->refresh();

        $result = $this->ticketing->call(fn () => $provider->requestRefund((string) $booking->pnr, $booking->supplier_reference));

        if ($result->status === BookingResult::FAILED) {
            $refund->update(['status' => 'requested', 'review_note' => $result->message]);
            throw new BusinessException('The supplier refused the refund: '.$result->message);
        }

        if ($result->status === BookingResult::UNCERTAIN) {
            $refund->update(['review_note' => 'Supplier result unknown. Confirm with the supplier before doing anything else.', 'supplier_refund_minor' => $supplierRefund, 'cancellation_fee_minor' => $fee]);
            throw new BusinessException('The supplier result is unknown. The refund stays in processing.');
        }

        $this->settle($refund->refresh(), $admin, $supplierRefund, $fee);
    }

    /** Credit the wallet. Also used after manually confirming a "processing" refund. */
    public function settle(Refund $refund, User $admin, int $supplierRefund, int $fee): void
    {
        DB::transaction(function () use ($refund, $admin, $supplierRefund, $fee) {
            $locked = Refund::whereKey($refund->id)->lockForUpdate()->firstOrFail();
            $booking = Booking::whereKey($locked->booking_id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'processing' || $fee < 0 || $fee >= $supplierRefund || $supplierRefund > $booking->supplierTotal()) {
                throw new BusinessException('This refund cannot be settled.');
            }

            $locked->update(['status' => 'approved', 'supplier_refund_minor' => $supplierRefund, 'cancellation_fee_minor' => $fee, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            $this->wallets->refund($locked, $booking);
            $booking->tickets()->update(['status' => 'refunded']);
            $booking->update(['status' => BookingStatus::Refunded]);
        });

        AuditLogger::log('refund.approved', $refund->reference, ['supplier_refund' => $supplierRefund, 'fee' => $fee], $refund->agency_id);
        $this->notifier->agency($refund->agency_id, 'Refund approved', "{$refund->reference} was credited to your wallet.", '/wallet');
    }

    public function reject(Refund $refund, User $admin, string $note): void
    {
        $changed = Refund::whereKey($refund->id)->where('status', 'requested')
            ->update(['status' => 'rejected', 'review_note' => $note, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);

        if ($changed !== 1) {
            throw new BusinessException('This refund is already being handled.');
        }

        AuditLogger::log('refund.rejected', $refund->reference, ['note' => $note], $refund->agency_id);
        $this->notifier->agency($refund->agency_id, 'Refund rejected', "{$refund->reference}: {$note}", '/refunds');
    }
}
