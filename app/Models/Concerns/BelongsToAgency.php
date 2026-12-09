<?php

namespace App\Models\Concerns;

use App\Models\Agency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * TENANT ISOLATION. When an agency user is signed in, every query on a model that
 * uses this trait is automatically limited to that agency. Another agency's record
 * therefore "does not exist" (404), even if someone edits the URL.
 *
 * Super Admins (agency_id = null) and console commands see all agencies.
 */
trait BelongsToAgency
{
    protected static function bootBelongsToAgency(): void
    {
        static::addGlobalScope('agency', function (Builder $query) {
            $agencyId = Auth::user()?->agency_id;

            if ($agencyId !== null) {
                $query->where($query->getModel()->getTable().'.agency_id', $agencyId);
            }
        });
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
