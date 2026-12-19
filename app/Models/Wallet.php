<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

/**
 * An agency's money balance, in ONE currency: "available" (spendable) and "reserved" (held for
 * bookings waiting for the supplier). Both are integers in minor units.
 *
 * Only WalletService changes it, and always while holding a row lock.
 */
class Wallet extends Model
{
    use BelongsToAgency;

    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];
}
