<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\Agency;
use App\Models\Booking;
use App\Models\FinancialTransaction;
use App\Models\LedgerAccount;
use App\Models\Refund;
use App\Models\Wallet;
use App\Support\Money;
use App\Support\Reference;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * THE ONLY CLASS THAT MOVES MONEY.
 *
 * Every movement is:
 *   - inside a database transaction,
 *   - protected by a row lock on the wallet (two bookings cannot spend the same money),
 *   - protected by a unique idempotency key (the same action cannot post twice),
 *   - written as balanced double-entry ledger lines (debits = credits).
 *
 * Agency money is a LIABILITY (we hold it for them). It becomes platform REVENUE
 * only for the service fee, and only when a ticket is confirmed.
 */
class WalletService
{
    public function deposit(Agency $agency, int $amount, string $key, string $description): FinancialTransaction
    {
        $currency = $agency->wallet->currency;

        return $this->post($agency->id, 'deposit', $key, $currency, $amount, $amount, 0, [
            ['platform:cash', 'debit', $amount],
            ["agency:{$agency->id}:available", 'credit', $amount],
        ], $description);
    }

    /** Hold funds while the supplier processes a booking. */
    public function reserve(Booking $booking): FinancialTransaction
    {
        $id = $booking->agency_id;
        $total = $booking->total_minor;

        return $this->post($id, 'reserve', "booking:{$booking->id}:reserve", $booking->currency, $total, -$total, $total, [
            ["agency:{$id}:available", 'debit', $total],
            ["agency:{$id}:reserved", 'credit', $total],
        ], "Funds held for {$booking->reference}", $booking->id);
    }

    /** Give held funds back after a definite failure or cancellation. */
    public function release(Booking $booking): FinancialTransaction
    {
        $this->assertNotSettled($booking, 'capture');
        $id = $booking->agency_id;
        $total = $booking->total_minor;

        return $this->post($id, 'release', "booking:{$booking->id}:release", $booking->currency, $total, $total, -$total, [
            ["agency:{$id}:reserved", 'debit', $total],
            ["agency:{$id}:available", 'credit', $total],
        ], "Funds released for {$booking->reference}", $booking->id);
    }

    /** Turn held funds into the final payment once the ticket is confirmed. */
    public function capture(Booking $booking): FinancialTransaction
    {
        $this->assertNotSettled($booking, 'release');
        $id = $booking->agency_id;
        $total = $booking->total_minor;

        return $this->post($id, 'booking_payment', "booking:{$booking->id}:capture", $booking->currency, $total, 0, -$total, [
            ["agency:{$id}:reserved", 'debit', $total],
            ["supplier:{$booking->supplier_code}:payable", 'credit', $booking->supplierTotal()],
            ['platform:fee_revenue', 'credit', $booking->service_fee_minor],
        ], "Ticket payment for {$booking->reference} (service fee ".Money::format($booking->service_fee_minor, $booking->currency).')', $booking->id);
    }

    public function refund(Refund $refund, Booking $booking): FinancialTransaction
    {
        $id = $booking->agency_id;
        $fromSupplier = $refund->supplier_refund_minor;
        $credit = $fromSupplier - $refund->cancellation_fee_minor;

        return $this->post($id, 'refund', "refund:{$refund->id}", $booking->currency, $credit, $credit, 0, [
            ["supplier:{$booking->supplier_code}:payable", 'debit', $fromSupplier],
            ["agency:{$id}:available", 'credit', $credit],
            ['platform:fee_revenue', 'credit', $refund->cancellation_fee_minor],
        ], "Refund {$refund->reference} for {$booking->reference}", $booking->id);
    }

    /** Owner-only correction. A positive amount credits the agency. */
    public function adjust(Agency $agency, int $signedAmount, string $reason, string $key): FinancialTransaction
    {
        $amount = abs($signedAmount);
        $agencyAccount = "agency:{$agency->id}:available";
        [$debit, $credit] = $signedAmount > 0 ? ['platform:adjustments', $agencyAccount] : [$agencyAccount, 'platform:adjustments'];

        return $this->post($agency->id, 'adjustment', "adjust:{$key}", $agency->wallet->currency, $amount, $signedAmount, 0, [
            [$debit, 'debit', $amount],
            [$credit, 'credit', $amount],
        ], "Adjustment: {$reason}");
    }

    /** Record money the platform paid to a supplier. No agency wallet changes. */
    public function paySupplier(string $supplierCode, string $currency, int $amount, string $note, string $key): FinancialTransaction
    {
        return $this->post(null, 'supplier_payment', "supplier:{$key}", $currency, $amount, 0, 0, [
            ["supplier:{$supplierCode}:payable", 'debit', $amount],
            ['platform:cash', 'credit', $amount],
        ], "Payment to {$supplierCode}: {$note}");
    }

    /** @param list<array{0: string, 1: string, 2: int}> $lines [account, direction, amount] */
    private function post(?int $agencyId, string $type, string $key, string $currency, int $amount, int $availableDelta, int $reservedDelta, array $lines, string $description, ?int $bookingId = null): FinancialTransaction
    {
        if ($amount <= 0) {
            throw new BusinessException('The amount must be greater than zero.');
        }

        return DB::transaction(function () use ($agencyId, $type, $key, $currency, $amount, $availableDelta, $reservedDelta, $lines, $description, $bookingId) {
            // lockForUpdate: anyone else touching this wallet waits until we commit.
            $wallet = $agencyId === null ? null : Wallet::withoutGlobalScopes()->where('agency_id', $agencyId)->lockForUpdate()->firstOrFail();

            // Already posted? Return the original instead of moving money twice.
            $existing = FinancialTransaction::withoutGlobalScopes()->where('idempotency_key', $key)->first();
            if ($existing) {
                return $existing;
            }

            if ($wallet && $wallet->currency !== $currency) {
                throw new BusinessException("This wallet only accepts {$wallet->currency}. Currencies are never mixed.");
            }

            $available = ($wallet->available_minor ?? 0) + $availableDelta;
            $reserved = ($wallet->reserved_minor ?? 0) + $reservedDelta;

            if ($available < 0 || $reserved < 0) {
                throw new BusinessException('Insufficient wallet balance for this operation.');
            }

            $this->assertBalanced($lines);

            $transaction = FinancialTransaction::create([
                'reference' => Reference::make('TXN'),
                'idempotency_key' => $key,
                'agency_id' => $agencyId,
                'user_id' => Auth::id(),
                'booking_id' => $bookingId,
                'type' => $type,
                'currency' => $currency,
                'amount_minor' => $amount,
                'available_before' => $wallet->available_minor ?? 0,
                'available_after' => $available,
                'reserved_before' => $wallet->reserved_minor ?? 0,
                'reserved_after' => $reserved,
                'description' => $description,
            ]);

            foreach ($lines as [$code, $direction, $lineAmount]) {
                if ($lineAmount === 0) {
                    continue;
                }

                $transaction->entries()->create([
                    'ledger_account_id' => $this->account($code, $currency, $agencyId)->id,
                    'direction' => $direction,
                    'amount_minor' => $lineAmount,
                ]);
            }

            $wallet?->update(['available_minor' => $available, 'reserved_minor' => $reserved]);

            return $transaction;
        }, attempts: 3); // retry automatically if the database detects a deadlock
    }

    /** @param list<array{0: string, 1: string, 2: int}> $lines */
    private function assertBalanced(array $lines): void
    {
        $sum = 0;

        foreach ($lines as [, $direction, $amount]) {
            if ($amount < 0) {
                throw new LogicException('Ledger amounts cannot be negative.');
            }
            $sum += $direction === 'debit' ? $amount : -$amount;
        }

        if ($sum !== 0) {
            throw new LogicException('Ledger entries do not balance.');
        }
    }

    /** Held funds are settled exactly once: captured OR released. */
    private function assertNotSettled(Booking $booking, string $other): void
    {
        if (FinancialTransaction::withoutGlobalScopes()->where('idempotency_key', "booking:{$booking->id}:{$other}")->exists()) {
            throw new LogicException("Booking {$booking->reference} is already settled.");
        }
    }

    private function account(string $code, string $currency, ?int $agencyId): LedgerAccount
    {
        $type = match (true) {
            $code === 'platform:cash' => 'asset',
            $code === 'platform:fee_revenue' => 'revenue',
            $code === 'platform:adjustments' => 'equity',
            default => 'liability',
        };

        return LedgerAccount::firstOrCreate(
            ['code' => $code, 'currency' => $currency],
            ['type' => $type, 'agency_id' => str_starts_with($code, 'agency:') ? $agencyId : null],
        );
    }
}
