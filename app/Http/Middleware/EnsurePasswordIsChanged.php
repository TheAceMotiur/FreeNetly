<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A login with a password that an admin set must choose a new password first.
 */
class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->must_change_password || $request->session()->has('impersonate_id')) {
            return $next($request);
        }

        if ($request->routeIs('password.change', 'password.change.store', 'logout')) {
            return $next($request);
        }

        return redirect()->route('password.change')
            ->with('status', 'Choose a new password before you continue.');
    }
}
