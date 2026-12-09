<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SecurityGuard;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stops a blocked address, enforces the sign-in allow list of an account and,
 * when asked, pushes an administrator to turn on two-factor.
 */
class AccountGuard
{
    public function __construct(private readonly SecurityGuard $guard) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->guard->isBlocked($request->ip())) {
            abort(429, 'This address is blocked after too many failed sign-ins. Try again later.');
        }

        $user = $request->user();

        if ($user instanceof User) {
            if (! $this->guard->ipAllowed($user, $request->ip())) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return to_route('login')->with('error', 'This address is not on the allow list of your account.');
            }

            $forceTwoFactor = (bool) config('panel.security.force_admin_2fa', false);

            if ($forceTwoFactor && $user->isAdmin() && ! $user->hasTwoFactor() && ! $request->routeIs('account.*', 'logout')) {
                return to_route('account.index')->with('error', 'Turn on two-factor before you use the admin pages.');
            }
        }

        return $next($request);
    }
}
