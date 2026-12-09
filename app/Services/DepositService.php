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

/** Manual payment registration and approval. Pending money is never spendable. */
class DepositService
{
    public function __construct(private WalletService $wallets, private Notifier $notifier) {}

    /** @param array<string, mixed> $data validated form input */
    public function register(User $user, array $data, UploadedFile $receipt): DepositRequest
    {
        $currency = $user->agency->wallet->currency;

        // Locking the wallet row makes two simultaneous submits wait their turn,
        // so the same payment cannot be registered twice.
        $deposit = DB::transaction(function () use ($user, $data, $receipt, $currency) {
            Wallet::where('agency_id', $user->agency_id)->lockForUpdate()->firstOrFail();

            $duplicate = DepositRequest::where('agency_id', $user->agency_id)
                ->where('transaction_reference', $data['transaction_reference'])
                ->where('status', '!=', 'rejected')
                ->exists();

            if ($duplicate) {
                throw new BusinessException('A payment with this transaction reference is already registered.');
            }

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

        AuditLogger::log('deposit.registered', $deposit->reference);
        $this->notifier->admins('New deposit request', "{$user->agency->name} registered ".Money::format($deposit->amount_minor, $currency).'.', "/deposits/{$deposit->id}");

        return $deposit;
    }

    public function approve(DepositRequest $deposit, User $admin): void
    {
        DB::transaction(function () use ($deposit, $admin) {
            // Lock and re-read: two clicks (or two admins) cannot both approve.
            $locked = $this->lockPending($deposit);

            $this->wallets->deposit($locked->agency, $locked->amount_minor, "deposit:{$locked->id}", "Approved deposit {$locked->reference}");

            $locked->update(['status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            AuditLogger::log('deposit.approved', $locked->reference, agencyId: $locked->agency_id);
        });

        $this->notifier->agency($deposit->agency_id, 'Deposit approved', "{$deposit->reference} has been added to your wallet.", '/wallet');
    }

    public function reject(DepositRequest $deposit, User $admin, string $reason): void
    {
        DB::transaction(function () use ($deposit, $admin, $reason) {
            $locked = $this->lockPending($deposit);
            $locked->update(['status' => 'rejected', 'rejection_reason' => $reason, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            AuditLogger::log('deposit.rejected', $locked->reference, ['reason' => $reason], $locked->agency_id);
        });

        $this->notifier->agency($deposit->agency_id, 'Deposit rejected', "{$deposit->reference}: {$reason}", "/deposits/{$deposit->id}");
    }

    private function lockPending(DepositRequest $deposit): DepositRequest
    {
        $locked = DepositRequest::whereKey($deposit->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== 'pending') {
            throw new BusinessException('This deposit has already been reviewed.');
        }

        return $locked;
    }
}
