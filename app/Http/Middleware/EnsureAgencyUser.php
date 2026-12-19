<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For actions that only make sense inside an agency (booking, paying...).
 * Registered as the "agency" route middleware in bootstrap/app.php. The platform owner has no
 * agency, so they are blocked here even though they pass every permission check.
 */
class EnsureAgencyUser
{
    /**
     * Allow the request only when the signed-in user belongs to an agency.
     *
     * @param  Request  $request  the incoming request
     * @param  Closure  $next  the next step in the request pipeline
     * @return Response the normal response
     */
    public function handle(Request $request, Closure $next): Response
    {
        // A user without an agency (the platform owner, or nobody signed in) gets "403 Forbidden".
        abort_if($request->user()?->agency_id === null, 403, 'This action is only for travel agency accounts.');

        // Agency user: continue.
        return $next($request);
    }
}
