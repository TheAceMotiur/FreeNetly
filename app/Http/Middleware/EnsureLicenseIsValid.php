<?php

namespace App\Http\Middleware;

use App\Services\BillingLicense;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The panel needs an active license. Without one, a signed-in user goes to
 * the License page and API requests get a JSON error. Guests (login, password
 * reset, two-factor) and the License page stay open, so the license can
 * always be checked or fixed.
 */
class EnsureLicenseIsValid
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('license.*', 'logout', 'impersonate.leave')) {
            return $next($request);
        }

        $api = $request->is('api/*');

        if (! $api && $request->user() === null) {
            return $next($request);
        }

        $state = app(BillingLicense::class)->state();

        if (! $api) {
            View::share('licenseNotice', $state['warning'] ?? null);
        }

        if ($state['allowed']) {
            return $next($request);
        }

        if ($api || $request->expectsJson()) {
            return response()->json([
                'message' => $state['message'],
                'reason' => $state['reason'],
            ], 403);
        }

        return redirect()->route('license.show')->with('error', $state['message']);
    }
}
