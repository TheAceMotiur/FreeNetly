<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A sandbox token can read, not write. It is safe to give a partner.
 */
class BlockSandboxWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->attributes->get('api_token');

        if ($token instanceof ApiToken && $token->sandbox && ! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return response()->json([
                'message' => 'This token is a sandbox token. It can read but not change data.',
            ], 403);
        }

        return $next($request);
    }
}
