<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;

/**
 * Records who did what. Never pass passwords, credentials or passport numbers.
 *
 * Used all through the booking, wallet and refund flow (e.g. "booking.created") so that
 * admins can later see a trail of important actions.
 */
class AuditLogger
{
    /**
     * Write one audit-log row.
     *
     * @param  string  $action  short code such as "deposit.approved"
     * @param  string|null  $subject  what it was about, usually a reference like a booking number
     * @param  array<string, mixed>  $details  extra safe information (no secrets!)
     * @param  int|null  $agencyId  agency to file this under; defaults to the logged-in user's agency
     */
    public static function log(string $action, ?string $subject = null, array $details = [], ?int $agencyId = null): void
    {
        // The user, agency and IP are taken from the current request, not passed in by callers.
        AuditLog::create([
            'user_id' => Auth::id(),
            'agency_id' => $agencyId ?? Auth::user()?->agency_id,
            'action' => $action,
            'subject' => $subject,
            'details' => $details,
            'ip_address' => request()->ip(),
        ]);
    }
}
