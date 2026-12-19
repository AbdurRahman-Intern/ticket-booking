<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A travel agency (the customer of the platform). Owns a wallet, users and bookings.
 *
 * Almost every record in the booking/wallet/refund flow belongs to an agency (agency_id), and
 * the BelongsToAgency scope uses that to keep agencies apart from each other.
 */
class Agency extends Model
{
    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    /**
     * Tells Laravel how to convert database columns into PHP values.
     *
     * show_publicly is stored as 0/1 in the database and used as true/false in PHP.
     *
     * @return array<string, string> column name => cast type
     */
    protected function casts(): array
    {
        return ['show_publicly' => 'boolean'];
    }

    /**
     * The people (agency admin and employees) who work for this agency.
     *
     * @return HasMany<User>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * This agency's single wallet, which holds its available and reserved money.
     *
     * @return HasOne<Wallet>
     */
    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    /**
     * All bookings made by this agency.
     *
     * @return HasMany<Booking>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Whether the agency may currently use the platform.
     *
     * @return bool true when the status is "active"
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
