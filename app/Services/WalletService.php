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
    /**
     * Add approved money to an agency's wallet (called when an admin approves a deposit request).
     *
     * Ledger: platform cash goes up (debit) and the agency's available balance goes up (credit).
     *
     * @param  Agency  $agency  the agency receiving the money
     * @param  int  $amount  amount in minor units (e.g. cents), must be above zero
     * @param  string  $key  unique idempotency key so the same deposit is never posted twice
     * @param  string  $description  text shown on the statement
     * @return FinancialTransaction the posted (or previously posted) transaction
     */
    public function deposit(Agency $agency, int $amount, string $key, string $description): FinancialTransaction
    {
        // The deposit must be in the wallet's own currency (post() double-checks this).
        $currency = $agency->wallet->currency;

        // available +amount, reserved unchanged.
        return $this->post($agency->id, 'deposit', $key, $currency, $amount, $amount, 0, [
            ['platform:cash', 'debit', $amount],
            ["agency:{$agency->id}:available", 'credit', $amount],
        ], $description);
    }

    /**
     * Hold funds while the supplier processes a booking.
     *
     * Moves the booking total from "available" to "reserved" so it cannot be spent twice.
     * Throws a BusinessException if the available balance is too low.
     *
     * @param  Booking  $booking  the new booking whose total should be held
     * @return FinancialTransaction the posted (or previously posted) transaction
     */
    public function reserve(Booking $booking): FinancialTransaction
    {
        $id = $booking->agency_id;
        // The total is already an integer in minor units, so no rounding is involved.
        $total = $booking->total_minor;

        // available -total, reserved +total. The key is per booking, so reserving twice does nothing.
        return $this->post($id, 'reserve', "booking:{$booking->id}:reserve", $booking->currency, $total, -$total, $total, [
            ["agency:{$id}:available", 'debit', $total],
            ["agency:{$id}:reserved", 'credit', $total],
        ], "Funds held for {$booking->reference}", $booking->id);
    }

    /**
     * Give held funds back after a definite failure or cancellation.
     *
     * Moves the booking total from "reserved" back to "available". Not allowed once the
     * booking has already been captured (paid).
     *
     * @param  Booking  $booking  the booking whose held money is returned
     * @return FinancialTransaction the posted (or previously posted) transaction
     */
    public function release(Booking $booking): FinancialTransaction
    {
        // Safety: money that was already captured must not also be released.
        $this->assertNotSettled($booking, 'capture');
        $id = $booking->agency_id;
        $total = $booking->total_minor;

        // available +total, reserved -total.
        return $this->post($id, 'release', "booking:{$booking->id}:release", $booking->currency, $total, $total, -$total, [
            ["agency:{$id}:reserved", 'debit', $total],
            ["agency:{$id}:available", 'credit', $total],
        ], "Funds released for {$booking->reference}", $booking->id);
    }

    /**
     * Turn held funds into the final payment once the ticket is confirmed.
     *
     * The reserved money leaves the agency's wallet and is split into two ledger credits:
     * what we owe the supplier, and our own service fee (which becomes platform revenue).
     * Not allowed if the booking was already released.
     *
     * @param  Booking  $booking  the ticketed booking being paid for
     * @return FinancialTransaction the posted (or previously posted) transaction
     */
    public function capture(Booking $booking): FinancialTransaction
    {
        // Safety: money that was already released must not also be captured.
        $this->assertNotSettled($booking, 'release');
        $id = $booking->agency_id;
        $total = $booking->total_minor;

        // available unchanged, reserved -total. Ledger lines balance because
        // total = supplier total + service fee (see Booking::supplierTotal()).
        return $this->post($id, 'booking_payment', "booking:{$booking->id}:capture", $booking->currency, $total, 0, -$total, [
            ["agency:{$id}:reserved", 'debit', $total],
            ["supplier:{$booking->supplier_code}:payable", 'credit', $booking->supplierTotal()],
            ['platform:fee_revenue', 'credit', $booking->service_fee_minor],
        ], "Ticket payment for {$booking->reference} (service fee ".Money::format($booking->service_fee_minor, $booking->currency).')', $booking->id);
    }

    /**
     * Pay a refund into the agency's wallet.
     *
     * The agency gets the supplier's refund minus our cancellation fee. The fee stays with us as
     * revenue. Throws a BusinessException if the resulting credit is not above zero.
     *
     * @param  Refund  $refund  the approved refund record (holds the amounts)
     * @param  Booking  $booking  the booking being refunded
     * @return FinancialTransaction the posted (or previously posted) transaction
     */
    public function refund(Refund $refund, Booking $booking): FinancialTransaction
    {
        $id = $booking->agency_id;
        // What the supplier gives back to us (minor units).
        $fromSupplier = $refund->supplier_refund_minor;
        // What the agency actually receives: supplier refund minus our cancellation fee.
        $credit = $fromSupplier - $refund->cancellation_fee_minor;

        // available +credit. We no longer owe the supplier that money (debit), the agency gets
        // $credit and the platform keeps the fee, so debits = credits.
        return $this->post($id, 'refund', "refund:{$refund->id}", $booking->currency, $credit, $credit, 0, [
            ["supplier:{$booking->supplier_code}:payable", 'debit', $fromSupplier],
            ["agency:{$id}:available", 'credit', $credit],
            ['platform:fee_revenue', 'credit', $refund->cancellation_fee_minor],
        ], "Refund {$refund->reference} for {$booking->reference}", $booking->id);
    }

    /**
     * Owner-only manual correction of a wallet balance.
     *
     * A positive amount adds money to the agency, a negative amount removes it. The other side
     * of the entry is the platform "adjustments" account.
     *
     * @param  Agency  $agency  the agency being corrected
     * @param  int  $signedAmount  minor units; positive = credit the agency, negative = debit it
     * @param  string  $reason  why the correction is made (shown on the statement)
     * @param  string  $key  unique key so the same adjustment is not applied twice
     * @return FinancialTransaction the posted (or previously posted) transaction
     */
    public function adjust(Agency $agency, int $signedAmount, string $reason, string $key): FinancialTransaction
    {
        // The ledger only stores positive amounts; the direction (debit/credit) carries the sign.
        $amount = abs($signedAmount);
        $agencyAccount = "agency:{$agency->id}:available";
        // Positive: platform adjustments pays the agency. Negative: the agency pays adjustments.
        [$debit, $credit] = $signedAmount > 0 ? ['platform:adjustments', $agencyAccount] : [$agencyAccount, 'platform:adjustments'];

        // available changes by the signed amount (so a negative one can fail if funds are too low).
        return $this->post($agency->id, 'adjustment', "adjust:{$key}", $agency->wallet->currency, $amount, $signedAmount, 0, [
            [$debit, 'debit', $amount],
            [$credit, 'credit', $amount],
        ], "Adjustment: {$reason}");
    }

    /**
     * Record money the platform paid to a supplier. No agency wallet changes.
     *
     * Ledger: we owe the supplier less (debit) and platform cash goes down (credit).
     *
     * @param  string  $supplierCode  which supplier was paid
     * @param  string  $currency  currency of the payment
     * @param  int  $amount  minor units, must be above zero
     * @param  string  $note  free text for the description
     * @param  string  $key  unique key so the same payment is not recorded twice
     * @return FinancialTransaction the posted (or previously posted) transaction
     */
    public function paySupplier(string $supplierCode, string $currency, int $amount, string $note, string $key): FinancialTransaction
    {
        // No agency involved (null), so there is no wallet to lock or change: both deltas are 0.
        return $this->post(null, 'supplier_payment', "supplier:{$key}", $currency, $amount, 0, 0, [
            ["supplier:{$supplierCode}:payable", 'debit', $amount],
            ['platform:cash', 'credit', $amount],
        ], "Payment to {$supplierCode}: {$note}");
    }

    /**
     * The single place where a financial transaction is written. All public methods above end here.
     *
     * Inside ONE database transaction it: locks the wallet, skips duplicates, checks currency and
     * balance, checks the ledger balances, saves the transaction, saves the ledger lines and finally
     * updates the wallet balances. If anything throws, nothing is saved.
     *
     * @param  int|null  $agencyId  agency whose wallet changes, or null when no wallet is involved
     * @param  string  $type  transaction type label (deposit, reserve, release, booking_payment ...)
     * @param  string  $key  unique idempotency key
     * @param  string  $currency  currency code, must match the wallet's currency
     * @param  int  $amount  headline amount in minor units, must be above zero
     * @param  int  $availableDelta  signed change to the wallet's available balance
     * @param  int  $reservedDelta  signed change to the wallet's reserved balance
     * @param  list<array{0: string, 1: string, 2: int}>  $lines  [account, direction, amount] ledger lines
     * @param  string  $description  text shown on the statement
     * @param  int|null  $bookingId  related booking, if any
     * @return FinancialTransaction the new transaction, or the earlier one if the key was already used
     */
    private function post(?int $agencyId, string $type, string $key, string $currency, int $amount, int $availableDelta, int $reservedDelta, array $lines, string $description, ?int $bookingId = null): FinancialTransaction
    {
        // Zero or negative amounts make no sense and could hide bugs.
        if ($amount <= 0) {
            throw new BusinessException('The amount must be greater than zero.');
        }

        // Everything inside succeeds together or is rolled back together.
        return DB::transaction(function () use ($agencyId, $type, $key, $currency, $amount, $availableDelta, $reservedDelta, $lines, $description, $bookingId) {
            // Load this agency's wallet (ignoring the per-agency scope, since admins post too).
            // lockForUpdate: anyone else touching this wallet waits until we commit.
            $wallet = $agencyId === null ? null : Wallet::withoutGlobalScopes()->where('agency_id', $agencyId)->lockForUpdate()->firstOrFail();

            // Idempotency: this check runs AFTER the lock, so two identical requests cannot both pass it.
            // Already posted? Return the original instead of moving money twice.
            $existing = FinancialTransaction::withoutGlobalScopes()->where('idempotency_key', $key)->first();
            if ($existing) {
                return $existing;
            }

            // Never mix currencies in one wallet.
            if ($wallet && $wallet->currency !== $currency) {
                throw new BusinessException("This wallet only accepts {$wallet->currency}. Currencies are never mixed.");
            }

            // Work out the new balances in integer minor units (no floats). With no wallet we start at 0.
            $available = ($wallet->available_minor ?? 0) + $availableDelta;
            $reserved = ($wallet->reserved_minor ?? 0) + $reservedDelta;

            // A wallet may never go negative: this is the "insufficient funds" check.
            if ($available < 0 || $reserved < 0) {
                throw new BusinessException('Insufficient wallet balance for this operation.');
            }

            // Double-entry rule: total debits must equal total credits before anything is saved.
            $this->assertBalanced($lines);

            // Save the transaction header with before/after balances so the history can be audited.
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

            // Save one ledger entry per line.
            foreach ($lines as [$code, $direction, $lineAmount]) {
                // Zero lines (e.g. a service fee of 0) carry no information, so they are skipped.
                if ($lineAmount === 0) {
                    continue;
                }

                // Find (or create) the ledger account for this code, then record the entry on it.
                $transaction->entries()->create([
                    'ledger_account_id' => $this->account($code, $currency, $agencyId)->id,
                    'direction' => $direction,
                    'amount_minor' => $lineAmount,
                ]);
            }

            // Finally store the new balances (skipped when there is no wallet). The row is still locked.
            $wallet?->update(['available_minor' => $available, 'reserved_minor' => $reserved]);

            return $transaction;
        }, attempts: 3); // retry automatically if the database detects a deadlock
    }

    /**
     * Check the double-entry rule: the sum of debits must equal the sum of credits.
     *
     * Throws a LogicException (a programmer mistake, not a user error) if not.
     *
     * @param  list<array{0: string, 1: string, 2: int}>  $lines  [account, direction, amount]
     */
    private function assertBalanced(array $lines): void
    {
        // Running total: debits add, credits subtract, so a balanced set ends at exactly 0.
        $sum = 0;

        foreach ($lines as [, $direction, $amount]) {
            // Amounts are always positive; the direction already says which way the money goes.
            if ($amount < 0) {
                throw new LogicException('Ledger amounts cannot be negative.');
            }
            $sum += $direction === 'debit' ? $amount : -$amount;
        }

        if ($sum !== 0) {
            throw new LogicException('Ledger entries do not balance.');
        }
    }

    /**
     * Held funds are settled exactly once: captured OR released.
     *
     * Looks for a transaction of the opposite kind for the same booking and refuses if it exists.
     *
     * @param  Booking  $booking  the booking being settled
     * @param  string  $other  the opposite action to look for ('capture' or 'release')
     */
    private function assertNotSettled(Booking $booking, string $other): void
    {
        // The idempotency key of the opposite action tells us if it already happened.
        if (FinancialTransaction::withoutGlobalScopes()->where('idempotency_key', "booking:{$booking->id}:{$other}")->exists()) {
            throw new LogicException("Booking {$booking->reference} is already settled.");
        }
    }

    /**
     * Find the ledger account for a code, creating it the first time it is needed.
     *
     * @param  string  $code  account code such as "platform:cash" or "agency:5:available"
     * @param  string  $currency  accounts are separate per currency
     * @param  int|null  $agencyId  agency to attach to when the code starts with "agency:"
     * @return LedgerAccount the existing or newly created account
     */
    private function account(string $code, string $currency, ?int $agencyId): LedgerAccount
    {
        // Accounting type: platform cash is an asset, fee income is revenue, manual corrections are
        // equity, and everything else (agency balances, supplier payables) is money we owe = liability.
        $type = match (true) {
            $code === 'platform:cash' => 'asset',
            $code === 'platform:fee_revenue' => 'revenue',
            $code === 'platform:adjustments' => 'equity',
            default => 'liability',
        };

        // Only agency accounts are linked to an agency; platform and supplier accounts are not.
        return LedgerAccount::firstOrCreate(
            ['code' => $code, 'currency' => $currency],
            ['type' => $type, 'agency_id' => str_starts_with($code, 'agency:') ? $agencyId : null],
        );
    }
}
