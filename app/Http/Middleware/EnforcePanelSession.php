<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * End a session after PANEL_SESSION_MINUTES without a click. This also covers
 * the "remember me" cookie, which the session lifetime does not.
 */
class EnforcePanelSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $minutes = (int) config('panel.session_minutes');
        $user = $request->user();

        if ($user === null || $minutes <= 0) {
            return $next($request);
        }

        $last = (int) $request->session()->get('panel_last_seen', 0);

        if ($last > 0 && (now()->timestamp - $last) > $minutes * 60) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->with('error', 'You were signed out after '.$minutes.' minutes without activity.');
        }

        $request->session()->put('panel_last_seen', now()->timestamp);

        return $next($request);
    }
}
