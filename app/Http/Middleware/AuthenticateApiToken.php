<?php

namespace App\Http\Middleware;

use App\Models\ApiRequestLog;
use App\Models\ApiToken;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads a Bearer token, or the WHM "Authorization: WHM user:token" header, and
 * signs the request in as the token owner. No session and no CSRF cookie.
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        $plain = $this->plainToken($request);

        if ($plain === null) {
            return $this->deny($request, 'An API token is required. Send it as a Bearer token.', 401);
        }

        $token = ApiToken::findPlain($plain);

        if (! $token instanceof ApiToken || $token->isExpired()) {
            return $this->deny($request, 'This API token is unknown or expired.', 401);
        }

        $user = $token->user;

        if (! $user instanceof User) {
            return $this->deny($request, 'This API token has no account.', 401);
        }

        if ($user->isSuspended()) {
            return $this->deny($request, 'This account is suspended.', 403);
        }

        if ($ability !== null && ! $token->allows($ability)) {
            return $this->deny($request, 'This token does not have the '.$ability.' ability.', 403);
        }

        if ($ability !== null && ! $token->hasScope([$ability])) {
            return $this->deny($request, 'This token scope does not allow this call.', 403);
        }

        if (! $token->permitsIp($request->ip())) {
            return $this->deny($request, 'This token does not allow this IP address.', 403);
        }

        $token->forceFill(['last_used_at' => now()])->save();

        $request->attributes->set('api_token', $token);
        $request->setUserResolver(static fn (): User => $user);

        $response = $next($request);

        ApiRequestLog::query()->create([
            'api_token_id' => $token->id,
            'user_id' => $user->id,
            'method' => $request->method(),
            'path' => '/'.$request->path(),
            'status' => $response->getStatusCode(),
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);

        return $response;
    }

    private function plainToken(Request $request): ?string
    {
        $header = trim((string) $request->header('Authorization', ''));

        if (preg_match('/^Bearer\s+(.+)$/i', $header, $matches) === 1) {
            return trim($matches[1]);
        }

        if (preg_match('/^WHM\s+[^:]+:(.+)$/i', $header, $matches) === 1) {
            return trim($matches[1]);
        }

        return $request->bearerToken();
    }

    private function deny(Request $request, string $message, int $status): JsonResponse
    {
        if ($request->is('json-api', 'json-api/*')) {
            return response()->json([
                'metadata' => [
                    'command' => 'auth',
                    'reason' => $message,
                    'result' => 0,
                    'version' => 1,
                ],
            ], $status);
        }

        return response()->json(['message' => $message], $status);
    }
}
