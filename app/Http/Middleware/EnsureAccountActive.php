<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out deactivated users and users of suspended agencies on their next request.
 *
 * It is registered for every web request in bootstrap/app.php. Without it, a user who was
 * switched off by the owner could keep using an old session until it expired.
 */
class EnsureAccountActive
{
    /**
     * Check the signed-in user is still allowed in; otherwise log them out.
     *
     * @param  Request  $request  the incoming request
     * @param  Closure  $next  the next step in the request pipeline
     * @return Response a redirect to the login page, or the normal response
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Who is signed in? This is null for guests, who are simply let through.
        $user = $request->user();

        // Block when the user itself is switched off, or when the user belongs to an agency that is
        // suspended. Platform staff (agency_id null) have no agency, so only the first test applies.
        if ($user && (! $user->is_active || ($user->agency_id !== null && ! $user->agency?->isActive()))) {
            // Log out and throw away the session data, then create a new CSRF token so the old
            // session cannot be reused.
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            // Send them to the login page with a message explaining why.
            return redirect()->route('login')->with('status', 'This account is not active. Contact ATAFlights.');
        }

        // Active user (or guest): continue to the controller.
        return $next($request);
    }
}
