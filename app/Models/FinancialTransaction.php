<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use App\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One money movement: deposit, reserve, release, booking payment, refund, adjustment or
 * supplier payment. Created only by WalletService::post().
 *
 * It stores the wallet balance before and after, and has ledger entries (double-entry lines).
 * The Immutable trait means it can never be edited or deleted afterwards.
 */
class FinancialTransaction extends Model
{
    use BelongsToAgency, Immutable;

    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    /**
     * The debit/credit lines of this transaction. They always balance.
     *
     * @return HasMany<LedgerEntry>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    /**
     * The user who triggered the movement (null for console/system actions).
     *
     * @return BelongsTo<User>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The booking this movement is about, if any.
     *
     * @return BelongsTo<Booking>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
