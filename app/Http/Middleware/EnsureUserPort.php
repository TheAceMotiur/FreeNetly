<?php

namespace App\Http\Middleware;

use App\Services\PanelPorts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The user tools live on the user port. Opening them on the admin port
 * sends the request back to the user panel.
 */
class EnsureUserPort
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('panel.enforce_ports') && PanelPorts::isAdminPort($request)) {
            return redirect()->to(PanelPorts::userUrl($request, $request->getRequestUri()));
        }

        return $next($request);
    }
}
