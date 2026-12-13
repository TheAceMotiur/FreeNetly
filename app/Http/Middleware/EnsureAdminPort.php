<?php

namespace App\Http\Middleware;

use App\Services\PanelPorts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin panel lives on its own port. Any admin page opened on the user
 * port is sent to the admin port.
 */
class EnsureAdminPort
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('panel.enforce_ports') && ! PanelPorts::isAdminPort($request)) {
            return redirect()->to(PanelPorts::adminUrl($request, $request->getRequestUri()));
        }

        return $next($request);
    }
}
