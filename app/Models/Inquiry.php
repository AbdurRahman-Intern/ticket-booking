<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A message sent through the public contact form. Not part of the money flow.
 */
class Inquiry extends Model
{
    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];
}
