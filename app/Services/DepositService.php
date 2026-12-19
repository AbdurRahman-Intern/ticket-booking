<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\DepositRequest;
use App\Models\User;
use App\Models\Wallet;
use App\Support\Money;
use App\Support\Reference;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Manual payment registration and approval. Pending money is never spendable.
 *
 * Start of the wallet flow: an agency registers a bank transfer with a receipt, a platform admin
 * approves or rejects it, and only on approval does WalletService credit the wallet.
 */
class DepositService
{
    /**
     * @param  WalletService  $wallets  used to credit the wallet on approval
     * @param  Notifier  $notifier  tells admins / agency about the outcome
     */
    public function __construct(private WalletService $wallets, private Notifier $notifier) {}

    /**
     * An agency user registers a payment they made. The wallet is NOT changed yet.
     *
     * Throws a BusinessException if the same transaction reference is already registered.
     *
     * @param  User  $user  the agency user registering the payment
     * @param  array<string, mixed>  $data  validated form input
     * @param  UploadedFile  $receipt  the uploaded proof of payment
     * @return DepositRequest the new request, with status pending
     */
    public function register(User $user, array $data, UploadedFile $receipt): DepositRequest
    {
        // Deposits are always in the wallet's own currency, not whatever the form says.
        $currency = $user->agency->wallet->currency;

        // Locking the wallet row makes two simultaneous submits wait their turn,
        // so the same payment cannot be registered twice.
        $deposit = DB::transaction(function () use ($user, $data, $receipt, $currency) {
            Wallet::where('agency_id', $user->agency_id)->lockForUpdate()->firstOrFail();

            // Same bank reference already registered (and not rejected) means a double submission or fraud.
            // Rejected ones are ignored so a corrected payment can be registered again.
            $duplicate = DepositRequest::where('agency_id', $user->agency_id)
                ->where('transaction_reference', $data['transaction_reference'])
                ->where('status', '!=', 'rejected')
                ->exists();

            // Stop here; the transaction rolls back and nothing is saved.
            if ($duplicate) {
                throw new BusinessException('A payment with this transaction reference is already registered.');
            }

            // Save the request. The amount text is converted to integer minor units by Money::parse().
            return DepositRequest::create([
                'reference' => Reference::make('DEP'),
                'agency_id' => $user->agency_id,          // from the session, never from the form
                'created_by' => $user->id,
                'amount_minor' => Money::parse($data['amount']),
                'currency' => $currency,
                'method' => $data['method'],
                'bank' => $data['bank'] ?? null,
                'transaction_reference' => $data['transaction_reference'],
                'payment_date' => $data['payment_date'],
                // The "local" disk is private: files are only served through a controller.
                'receipt_path' => $receipt->store("receipts/{$user->agency_id}", 'local'),
                'notes' => $data['notes'] ?? null,
            ]);
        });

        // After the transaction: record the action and tell the platform admins there is something to review.
        AuditLogger::log('deposit.registered', $deposit->reference);
        $this->notifier->admins('New deposit request', "{$user->agency->name} registered ".Money::format($deposit->amount_minor, $currency).'.', "/deposits/{$deposit->id}");

        return $deposit;
    }

    /**
     * A platform admin approves a pending deposit: the money is added to the agency's wallet.
     *
     * Throws a BusinessException if it was already approved or rejected.
     *
     * @param  DepositRequest  $deposit  the request to approve
     * @param  User  $admin  the admin approving it
     */
    public function approve(DepositRequest $deposit, User $admin): void
    {
        // Crediting the wallet and marking the request approved must happen together.
        DB::transaction(function () use ($deposit, $admin) {
            // Lock and re-read: two clicks (or two admins) cannot both approve.
            $locked = $this->lockPending($deposit);

            // Credit the wallet. The key "deposit:<id>" means even a retry cannot credit it twice.
            $this->wallets->deposit($locked->agency, $locked->amount_minor, "deposit:{$locked->id}", "Approved deposit {$locked->reference}");

            // Status change: pending -> approved, with who and when for the audit trail.
            $locked->update(['status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            AuditLogger::log('deposit.approved', $locked->reference, agencyId: $locked->agency_id);
        });

        // Outside the transaction so an email problem cannot undo the approval.
        $this->notifier->agency($deposit->agency_id, 'Deposit approved', "{$deposit->reference} has been added to your wallet.", '/wallet');
    }

    /**
     * A platform admin rejects a pending deposit. No money moves.
     *
     * Throws a BusinessException if it was already reviewed.
     *
     * @param  DepositRequest  $deposit  the request to reject
     * @param  User  $admin  the admin rejecting it
     * @param  string  $reason  explanation shown to the agency
     */
    public function reject(DepositRequest $deposit, User $admin, string $reason): void
    {
        DB::transaction(function () use ($deposit, $admin, $reason) {
            // Lock and check it is still pending, so an approved deposit cannot be rejected afterwards.
            $locked = $this->lockPending($deposit);
            // Status change: pending -> rejected, with the reason and reviewer.
            $locked->update(['status' => 'rejected', 'rejection_reason' => $reason, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            AuditLogger::log('deposit.rejected', $locked->reference, ['reason' => $reason], $locked->agency_id);
        });

        // Tell the agency why, after the database work is safely committed.
        $this->notifier->agency($deposit->agency_id, 'Deposit rejected', "{$deposit->reference}: {$reason}", "/deposits/{$deposit->id}");
    }

    /**
     * Re-read a deposit with a row lock and make sure it is still pending.
     *
     * Must be called inside a database transaction (the lock lasts until it ends).
     *
     * @param  DepositRequest  $deposit  the request (possibly stale) to reload
     * @return DepositRequest the fresh, locked copy
     */
    private function lockPending(DepositRequest $deposit): DepositRequest
    {
        // Fresh copy from the database, locked so no one else can review it at the same time.
        $locked = DepositRequest::whereKey($deposit->id)->lockForUpdate()->firstOrFail();

        // Already approved or rejected by someone else (or a double click).
        if ($locked->status !== 'pending') {
            throw new BusinessException('This deposit has already been reviewed.');
        }

        return $locked;
    }
}
