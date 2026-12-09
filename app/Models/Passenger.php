<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

class Passenger extends Model
{
    use BelongsToAgency;

    // Only ever filled with validated or server-calculated data.
    protected $guarded = ['id'];

    // Never serialised by accident into a page or log.
    protected $hidden = ['passport_number'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'passport_expiry' => 'date', 'passport_number' => 'encrypted'];
    }

    /** Show only the last 3 characters of a passport number in lists. */
    public function maskedPassport(): ?string
    {
        return $this->passport_number ? '••••'.substr($this->passport_number, -3) : null;
    }
}
