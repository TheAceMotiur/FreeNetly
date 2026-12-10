<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When the operator turns PANEL_FORCE_ADMIN_2FA on, an administrator or a
 * reseller must sign in with a second factor. The account page and the sign
 * out route stay open, so the second factor can be added.
 */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) config('panel.security.force_admin_2fa')) {
            return $next($request);
        }

        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if (! in_array($user->role, [UserRole::Admin, UserRole::Reseller], true)) {
            return $next($request);
        }

        if ($user->hasTwoFactor()) {
            return $next($request);
        }

        if ($request->routeIs('account.*', 'logout', 'two-factor.*', 'password.*', 'login')) {
            return $next($request);
        }

        return redirect()
            ->route('account.index')
            ->with('error', 'Two-factor sign-in is required for your role. Turn it on below.');
    }
}
