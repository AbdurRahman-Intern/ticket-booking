<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request to get money back for a ticketed booking.
 *
 * Status goes requested -> processing -> approved, or requested -> rejected (see RefundService).
 * Amounts (supplier refund and our cancellation fee) are integers in minor units.
 */
class Refund extends Model
{
    use BelongsToAgency;

    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    // Defaults for a new refund: status "requested" and no money decided yet.
    protected $attributes = ['status' => 'requested', 'supplier_refund_minor' => 0, 'cancellation_fee_minor' => 0];

    /**
     * Tells Laravel how to convert database columns into PHP values.
     *
     * reviewed_at becomes a date-time.
     *
     * @return array<string, string> column name => cast type
     */
    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    /**
     * The booking being refunded.
     *
     * @return BelongsTo<Booking>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
