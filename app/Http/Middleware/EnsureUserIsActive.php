<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Sign a suspended account out on its next request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isSuspended() !== true) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with(
            'error',
            'This account is suspended. Contact the administrator.',
        );
    }
}
