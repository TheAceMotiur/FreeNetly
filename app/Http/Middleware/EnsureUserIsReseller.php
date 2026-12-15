<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsReseller
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->isReseller(), 403, 'This page is for a reseller account.');

        return $next($request);
    }
}
