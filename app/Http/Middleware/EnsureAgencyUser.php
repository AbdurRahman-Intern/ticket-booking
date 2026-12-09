<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** For actions that only make sense inside an agency (booking, paying...). */
class EnsureAgencyUser
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->agency_id === null, 403, 'This action is only for travel agency accounts.');

        return $next($request);
    }
}
