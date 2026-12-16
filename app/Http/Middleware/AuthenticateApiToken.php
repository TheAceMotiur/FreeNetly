<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * API requests use "Authorization: Bearer fn_...". The panel stores only the
 * hash, so a lost token cannot be read back.
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();

        if ($plain === null || ! str_starts_with($plain, 'fn_')) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $token = ApiToken::with('user')->where('token_hash', hash('sha256', $plain))->first();

        if ($token === null || $token->user === null || $token->user->suspended_at !== null) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true) && ! $token->canWrite()) {
            return response()->json(['message' => 'This token can only read. Make a token with read and write access for this action.'], 403);
        }

        $token->forceFill(['last_used_at' => now()])->save();
        Auth::setUser($token->user);
        $request->setUserResolver(fn () => $token->user);

        return $next($request);
    }
}
