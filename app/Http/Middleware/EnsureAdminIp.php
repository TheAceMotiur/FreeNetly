<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Optional allow list for the admin panel. Set PANEL_ADMIN_IPS to one or more
 * addresses or networks, separated by commas. An empty list allows everyone.
 */
class EnsureAdminIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = array_values(array_filter(array_map('trim', explode(',', (string) config('panel.admin_ips')))));

        if ($allowed !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowed)) {
            abort(403, 'This address cannot open the admin panel.');
        }

        return $next($request);
    }
}
