<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTwoFactorForPrivilegedUsers
{
    private const PRIVILEGED_ROLES = ['super-admin', 'management', 'trader', 'compliance', 'finance', 'operations', 'risk-officer', 'investor'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ($user->hasRole(...self::PRIVILEGED_ROLES) || $user->hasPermissionTo('users.manage') || $user->hasPermissionTo('users.invite') || $user->hasPermissionTo('roles.manage')) && ! $user->hasEnabledTwoFactorAuthentication()) {
            return redirect()->route('security.settings')->with('notice', 'Set up and confirm two-factor authentication before entering privileged areas.');
        }

        return $next($request);
    }
}
