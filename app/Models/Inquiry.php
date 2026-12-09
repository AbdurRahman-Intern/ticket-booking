<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Inquiry extends Model
{
    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];
}
