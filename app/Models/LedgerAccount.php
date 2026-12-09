<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LedgerAccount extends Model
{
    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    /** Balance in the account's natural direction (assets grow with debits). */
    public function balance(): int
    {
        $debit = (int) $this->entries()->where('direction', 'debit')->sum('amount_minor');
        $credit = (int) $this->entries()->where('direction', 'credit')->sum('amount_minor');

        return $this->type === 'asset' ? $debit - $credit : $credit - $debit;
    }
}
