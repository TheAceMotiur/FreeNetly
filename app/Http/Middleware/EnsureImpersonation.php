<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keep an impersonation session honest. The admin who started it must still
 * exist and still be an active admin. Otherwise the session ends.
 */
class EnsureImpersonation
{
    public function handle(Request $request, Closure $next): Response
    {
        $adminId = $request->session()->get('impersonate_id');

        if ($adminId === null) {
            return $next($request);
        }

        $admin = User::find($adminId);

        if ($admin === null || ! $admin->isAdmin() || $admin->isSuspended()) {
            $request->session()->forget('impersonate_id');
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'The admin login of this impersonation session is no longer valid.');
        }

        return $next($request);
    }
}
