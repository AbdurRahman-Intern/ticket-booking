<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeRule extends Model
{
    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['per_passenger' => 'boolean', 'is_active' => 'boolean'];
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
