<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

class Wallet extends Model
{
    use BelongsToAgency;

    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];
}
