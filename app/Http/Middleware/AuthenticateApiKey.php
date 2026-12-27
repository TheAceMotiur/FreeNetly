<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiKey
{
    /**
     * Sign the request in as the customer who owns the API key.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken() ?: $request->header('X-API-Key');
        $token = is_string($token) ? trim($token) : '';

        if ($token === '') {
            return response()->json([
                'message' => 'Add an API key in the Authorization: Bearer header or the X-API-Key header.',
            ], 401);
        }

        $key = ApiKey::findByToken($token);
        $user = $key?->user;

        if (! $key || ! $user) {
            return response()->json(['message' => 'This API key is not valid or it was revoked.'], 401);
        }

        $key->forceFill(['last_used_at' => now()])->saveQuietly();

        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
