<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A rule that defines our service fee (for bookings) or cancellation fee.
 *
 * The scope decides who it applies to (agency, airline, supplier or global). Fixed rules hold
 * minor units; percentage rules hold basis points (1% = 100). FeeCalculator picks the rule.
 */
class FeeRule extends Model
{
    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    /**
     * Tells Laravel how to convert database columns into PHP values.
     *
     * per_passenger and is_active become booleans.
     *
     * @return array<string, string> column name => cast type
     */
    protected function casts(): array
    {
        return ['per_passenger' => 'boolean', 'is_active' => 'boolean'];
    }

    /**
     * The agency this rule is for (only used by rules with scope "agency").
     *
     * @return BelongsTo<Agency>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
