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
    /**
     * Laravel runs this automatically when the model boots (name = "boot" + trait name).
     * It registers a filter that is added to every query on the model.
     *
     * @return void
     */
    protected static function bootBelongsToAgency(): void
    {
        static::addGlobalScope('agency', function (Builder $query) {
            // The signed-in user's agency. Null means platform staff or no user (console), so no filter.
            $agencyId = Auth::user()?->agency_id;

            if ($agencyId !== null) {
                // Only rows of the user's own agency; the table name avoids clashes when joining tables.
                $query->where($query->getModel()->getTable().'.agency_id', $agencyId);
            }
        });
    }

    /**
     * The agency that owns this record.
     *
     * @return BelongsTo<Agency>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
