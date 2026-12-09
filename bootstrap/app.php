<?php

use App\Exceptions\BusinessException;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureAgencyUser;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            EnsureAccountActive::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'agency' => EnsureAgencyUser::class,
            'superadmin' => EnsureSuperAdmin::class,
        ]);

        // Supplier webhooks carry no CSRF token; they are verified by HMAC signature.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never keep passport numbers or supplier secrets in the session after an error.
        $secrets = ['passengers', 'passport_number', 'client_id', 'client_secret', 'webhook_secret'];
        $exceptions->dontFlash([...$secrets, 'current_password', 'password', 'password_confirmation']);

        // Show expected business errors as a message, not as a crash page.
        $exceptions->render(function (BusinessException $e, Request $request) use ($secrets) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withInput($request->except($secrets));
        });
        $exceptions->dontReport(BusinessException::class);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
