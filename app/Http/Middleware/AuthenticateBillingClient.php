<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Check the shared key that other apps send to /api/v1/billing.
 * The key is saved in Admin -> Integrations -> Shared billing API.
 */
class AuthenticateBillingClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = trim((string) config('billing.api_key'));

        if ($expected === '') {
            return response()->json([
                'message' => 'The billing API is not set up. Create a key in Admin -> Integrations -> Shared billing API.',
            ], 503);
        }

        $token = $request->bearerToken() ?: $request->header('X-Billing-Key');
        $token = is_string($token) ? trim($token) : '';

        if ($token === '' || ! hash_equals($expected, $token)) {
            return response()->json([
                'message' => 'This billing API key is not valid.',
            ], 401);
        }

        return $next($request);
    }
}
