<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * Props available on every page. Only share what the interface needs.
     * The permission list merely hides menu items; the server checks again on every request.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user?->only(['id', 'name', 'email', 'email_verified_at']),
                'isSuperAdmin' => $user?->isSuperAdmin() ?? false,
                'permissions' => $user
                    ? array_values(array_filter(array_map(fn (Permission $p) => $p->value, Permission::cases()), fn (string $p) => $user->can($p)))
                    : [],
                'agency' => $user?->agency?->only(['name', 'code', 'logo_path']),
            ],
            'unreadNotifications' => fn () => $user?->unreadNotifications()->count() ?? 0,
        ];
    }
}
