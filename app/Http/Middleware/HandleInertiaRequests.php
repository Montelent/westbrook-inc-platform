<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'appName' => config('app.name'),
            'auth' => ['user' => $request->user() ? [
                'id' => $request->user()->id, 'name' => $request->user()->name, 'email' => $request->user()->email,
                'roles' => $request->user()->roles()->pluck('name'),
                'twoFactorEnabled' => $request->user()->hasEnabledTwoFactorAuthentication(),
            ] : null],
            'flash' => ['status' => fn () => $request->session()->get('status'), 'notice' => fn () => $request->session()->get('notice')],
            'notificationsUnreadCount' => fn () => $request->user()?->unreadNotifications()->count() ?? 0,
        ];
    }
}
