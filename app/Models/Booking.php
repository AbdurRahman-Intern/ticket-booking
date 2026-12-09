<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    use BelongsToAgency;

    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status' => BookingStatus::class, 'offer' => 'array', 'fee_rule' => 'array', 'departure_at' => 'datetime', 'ticketed_at' => 'datetime', 'is_demo' => 'boolean'];
    }

    public function passengers(): HasMany
    {
        return $this->hasMany(BookingPassenger::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Fare + taxes + supplier charges: what is owed to the supplier. */
    public function supplierTotal(): int
    {
        return $this->fare_minor + $this->taxes_minor + $this->supplier_fees_minor;
    }
}
