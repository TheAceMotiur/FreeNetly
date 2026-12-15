<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Trust the reverse proxies that the panel names in PANEL_TRUSTED_PROXIES.
 *
 * The list is read from the config at request time. A cached config would
 * give env() nothing, so this middleware replaces the old bootstrap check.
 */
class TrustPanelProxy
{
    public function handle(Request $request, Closure $next): Response
    {
        $proxies = trim((string) config('panel.trusted_proxies', ''));

        if ($proxies !== '') {
            $list = $proxies === '*'
                ? ['0.0.0.0/0', '::/0']
                : array_values(array_filter(array_map('trim', explode(',', $proxies))));

            $request->setTrustedProxies($list, Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_PREFIX);
        }

        return $next($request);
    }
}
