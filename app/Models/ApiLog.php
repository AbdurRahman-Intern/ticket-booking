<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A record of one call to a supplier API, kept for debugging and support.
 * (Never store secrets or passport numbers in it.)
 */
class ApiLog extends Model
{
    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];
}
