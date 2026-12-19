<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One account in the double-entry ledger, e.g. "platform:cash", "agency:5:available" or
 * "supplier:duffel:payable". Created on demand by WalletService. Separate per currency.
 * Its type (asset, liability, revenue, equity) decides how its balance is calculated.
 */
class LedgerAccount extends Model
{
    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    /**
     * All ledger lines posted to this account.
     *
     * @return HasMany<LedgerEntry>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    /** Balance in the account's natural direction (assets grow with debits). */
    public function balance(): int
    {
        // Add up all debit lines and all credit lines (integer minor units; sum() may return a string).
        $debit = (int) $this->entries()->where('direction', 'debit')->sum('amount_minor');
        $credit = (int) $this->entries()->where('direction', 'credit')->sum('amount_minor');

        // Assets grow with debits; everything else (liabilities, revenue, equity) grows with credits.
        return $this->type === 'asset' ? $debit - $credit : $credit - $debit;
    }
}
