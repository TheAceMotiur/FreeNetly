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

        $license = app(BillingLicense::class);
        $state = $license->state();

        if (! $api) {
            View::share('licenseNotice', $state['warning'] ?? null);
            View::share('licenseAllowsApi', $license->canUseApi($state));
            View::share('licenseAllowsReseller', $license->canUseReseller($state));
        }

        if ($state['allowed']) {
            $feature = match (true) {
                $request->routeIs('api.*', 'api-tokens.*', 'admin.api.*') => 'api',
                $request->routeIs('reseller.*', 'resellers.*') => 'reseller',
                default => null,
            };

            if ($feature === null) {
                return $next($request);
            }

            $pro = $feature === 'api'
                ? $license->canUseApi($state)
                : $license->canUseReseller($state);

            if ($pro) {
                return $next($request);
            }

            $message = match ($feature) {
                'api' => 'API access is available on the Pro plan. Upgrade your license on freenetly.com.',
                default => 'The reseller system is available on the Pro plan. Upgrade your license on freenetly.com.',
            };

            if ($api || $request->expectsJson()) {
                return response()->json([
                    'message' => $message,
                    'reason' => 'pro_required',
                ], 403);
            }

            if ($request->isMethod('GET')) {
                abort(403, $message);
            }

            return back()->with('error', $message);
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
