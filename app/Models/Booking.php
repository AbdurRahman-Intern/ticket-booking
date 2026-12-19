<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A flight booking made by an agency: the heart of the booking flow.
 *
 * Life cycle (see BookingStatus): pending -> reserved -> ticketing -> ticketed, or failed /
 * cancelled / reconciliation / refunded. It stores a snapshot of the price in minor units
 * (integer cents) so later fee changes never alter what was quoted.
 */
class Booking extends Model
{
    use BelongsToAgency;

    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    /**
     * Tells Laravel how to convert database columns into PHP values.
     *
     * status becomes the BookingStatus enum, offer and fee_rule are JSON arrays, dates become Carbon
date objects and is_demo becomes a boolean.
     *
     * @return array<string, string> column name => cast type
     */
    protected function casts(): array
    {
        return ['status' => BookingStatus::class, 'offer' => 'array', 'fee_rule' => 'array', 'departure_at' => 'datetime', 'ticketed_at' => 'datetime', 'is_demo' => 'boolean'];
    }

    /**
     * The travellers on this booking (a snapshot of their details).
     *
     * @return HasMany<BookingPassenger>
     */
    public function passengers(): HasMany
    {
        return $this->hasMany(BookingPassenger::class);
    }

    /**
     * The tickets issued for this booking (one per passenger once ticketed).
     *
     * @return HasMany<Ticket>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /**
     * Refund requests made for this booking.
     *
     * @return HasMany<Refund>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /**
     * The user who made the booking.
     *
     * @return BelongsTo<User>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Fare + taxes + supplier charges: what is owed to the supplier. */
    public function supplierTotal(): int
    {
        // All three parts are integers in minor units, so the sum is exact (no float rounding).
        return $this->fare_minor + $this->taxes_minor + $this->supplier_fees_minor;
    }
}
