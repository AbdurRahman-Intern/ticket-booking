<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A flight supplier (airline/GDS connection) with health statistics and encrypted API credentials.
 */
class Supplier extends Model
{
    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    // Never include the credentials when the model is turned into JSON or logged.
    protected $hidden = ['credentials'];

    /**
     * Tells Laravel how to convert database columns into PHP values.
     *
     * credentials are encrypted in the database and read back as an array; dates become Carbon objects.
     *
     * @return array<string, string> column name => cast type
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'credentials' => 'encrypted:array', 'last_success_at' => 'datetime'];
    }

    /** Keep health statistics for the supplier screen. */
    public function recordCall(bool $successful, int $durationMs): void
    {
        // whereKey: update only THIS supplier's counters.
        // Increment the counters in the database itself, which stays correct even if two requests run at once.
        // error_count goes up by 1 only for failed calls.
        static::query()->whereKey($this->id)->incrementEach(['request_count' => 1, 'error_count' => $successful ? 0 : 1, 'total_response_ms' => $durationMs]);

        // Remember when the supplier last worked, for the health screen.
        if ($successful) {
            $this->update(['last_success_at' => now()]);
        }
    }
}
