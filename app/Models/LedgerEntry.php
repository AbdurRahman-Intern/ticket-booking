<?php

namespace App\Models;

use App\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single debit or credit line of a FinancialTransaction. Append-only (Immutable).
 */
class LedgerEntry extends Model
{
    use Immutable;

    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    /**
     * The ledger account this line was posted to.
     *
     * @return BelongsTo<LedgerAccount>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }
}
