<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;

/** Records who did what. Never pass passwords, credentials or passport numbers. */
class AuditLogger
{
    /** @param array<string, mixed> $details */
    public static function log(string $action, ?string $subject = null, array $details = [], ?int $agencyId = null): void
    {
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
