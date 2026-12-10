<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The same Idempotency-Key on the same token returns the first answer. A
 * retry cannot make a second account or a second site.
 */
class EnsureIdempotency
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = trim((string) $request->header('Idempotency-Key'));

        if ($key === '' || ! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        $token = $request->attributes->get('api_token');
        $tokenId = $token instanceof ApiToken ? $token->id : null;

        $record = IdempotencyKey::query()
            ->where('api_token_id', $tokenId)
            ->where('key', $key)
            ->first();

        if ($record !== null) {
            return response((string) $record->response, $record->status)
                ->header('Content-Type', 'application/json')
                ->header('Idempotent-Replayed', 'true');
        }

        $response = $next($request);

        if ($response->getStatusCode() < 500) {
            IdempotencyKey::query()->updateOrCreate(
                ['api_token_id' => $tokenId, 'key' => $key],
                ['status' => $response->getStatusCode(), 'response' => $response->getContent(), 'created_at' => now()],
            );

            IdempotencyKey::query()->where('created_at', '<', now()->subDay())->delete();
        }

        return $response;
    }
}
