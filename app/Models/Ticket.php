<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An issued e-ticket for one passenger of a booking. Created when the booking is ticketed (TicketingService).
 */
class Ticket extends Model
{
    use BelongsToAgency;

    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    // A new ticket starts as "issued" (it becomes "refunded" if the booking is refunded).
    protected $attributes = ['status' => 'issued'];

    /**
     * Tells Laravel how to convert database columns into PHP values.
     *
     * issued_at becomes a date-time, is_demo a boolean.
     *
     * @return array<string, string> column name => cast type
     */
    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'is_demo' => 'boolean'];
    }

    /**
     * The booking this ticket belongs to.
     *
     * @return BelongsTo<Booking>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * The booking passenger this ticket is for.
     *
     * @return BelongsTo<BookingPassenger>
     */
    public function passenger(): BelongsTo
    {
        return $this->belongsTo(BookingPassenger::class, 'booking_passenger_id');
    }
}
