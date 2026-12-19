<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets only the platform owner (Super Admin) through. Registered as the "superadmin" route
 * middleware in bootstrap/app.php and used for the whole /admin area in routes/web.php.
 */
class EnsureSuperAdmin
{
    /**
     * Allow the request only for the Super Admin.
     *
     * @param  Request  $request  the incoming request
     * @param  Closure  $next  the next step in the request pipeline
     * @return Response the normal response
     */
    public function handle(Request $request, Closure $next): Response
    {
        // "=== true" makes sure a missing user (guest) or a null answer is also refused with 403.
        abort_unless($request->user()?->isSuperAdmin() === true, 403);

        // Owner: continue.
        return $next($request);
    }
}
