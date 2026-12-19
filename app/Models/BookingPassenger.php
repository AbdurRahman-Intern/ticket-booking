<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One traveller on one booking, with the details sent to the airline (a copy made at booking time).
 *
 * Passport numbers are encrypted in the database and hidden from JSON/logs.
 */
class BookingPassenger extends Model
{
    use BelongsToAgency;

    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    // Never serialised by accident into a page or log.
    protected $hidden = ['passport_number'];

    /**
     * Tells Laravel how to convert database columns into PHP values.
     *
     * Dates become date objects; passport_number is encrypted when saved and decrypted when read.
     *
     * @return array<string, string> column name => cast type
     */
    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'passport_expiry' => 'date', 'passport_number' => 'encrypted'];
    }

    /** Show only the last 3 characters of a passport number in lists. */
    public function maskedPassport(): ?string
    {
        // Only the last 3 characters are shown; the rest becomes dots so the full number is not exposed.
        return $this->passport_number ? '••••'.substr($this->passport_number, -3) : null;
    }

    /**
     * The booking this traveller belongs to.
     *
     * @return BelongsTo<Booking>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * The ticket issued for this traveller, once the booking is ticketed.
     *
     * @return HasOne<Ticket>
     */
    public function ticket(): HasOne
    {
        return $this->hasOne(Ticket::class);
    }
}
