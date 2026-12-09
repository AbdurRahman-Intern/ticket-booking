<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'credentials' => 'encrypted:array', 'last_success_at' => 'datetime'];
    }

    /** Keep health statistics for the supplier screen. */
    public function recordCall(bool $successful, int $durationMs): void
    {
        // whereKey: update only THIS supplier's counters.
        static::query()->whereKey($this->id)->incrementEach(['request_count' => 1, 'error_count' => $successful ? 0 : 1, 'total_response_ms' => $durationMs]);

        if ($successful) {
            $this->update(['last_success_at' => now()]);
        }
    }
}
