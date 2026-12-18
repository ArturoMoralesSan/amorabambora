<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Admin\NotificationController;
use App\Support\Settings;
use App\View\Composers\MenuComposer;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),

            'name' => config('app.name'),

            'auth' => [
                'user' => $user,
                'roles' => fn () => $user?->getRoleNames() ?? [],
                'can' => fn () => $user?->hasRole('SuperAdmin') ? ['*'] : ($user?->getAllPermissions()->pluck('name') ?? []),
            ],

            'business' => fn () => app(Settings::class)->public(),

            'profile' => fn () => $user?->profile,

            'sidebarOpen' => ! $request->hasCookie('sidebar_state')
                || $request->cookie('sidebar_state') === 'true',

            'menus' => fn () => app(MenuComposer::class)->getMenus(),

            'notifications' => fn () => $user ? NotificationController::summary($user) : null,
        ];
    }
}
