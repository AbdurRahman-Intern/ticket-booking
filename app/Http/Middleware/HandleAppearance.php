<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads the visitor's light/dark/system theme choice (stored in the "appearance" cookie) and
 * shares it with the main Blade view, so the page can apply the theme before React loads
 * (this avoids a flash of the wrong theme).
 */
class HandleAppearance
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // "system" means: follow the visitor's device setting when no choice was saved yet.
        View::share('appearance', $request->cookie('appearance') ?? 'system');

        return $next($request);
    }
}
