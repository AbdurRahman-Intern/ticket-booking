<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Reference data: an airport (code, name, city) used by the flight search form.
 */
class Airport extends Model
{
    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];
}
