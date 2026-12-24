<?php

namespace App\Http\Middleware;

use App\Services\PanelPorts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keep the admin panel and the user panel on separate sessions.
 *
 * Browsers share cookies between ports on the same host. The admin port
 * (2087) therefore gets its own session cookie name. Then a login or a
 * logout in one panel does not change the other panel.
 *
 * The session starts later in the request, so this change takes effect
 * before Laravel reads the session cookie.
 */
class SeparatePanelSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = PanelPorts::isAdminPort($request);
        config(['panel.admin_session' => $admin]);

        $base = (string) config('session.cookie', 'laravel-session');

        if (str_ends_with($base, '-admin')) {
            $base = substr($base, 0, -6);
        }

        $name = $admin ? $base.'-admin' : $base;
        config(['session.cookie' => $name]);

        // The session can already exist in a long-running worker. Give it the
        // same name as the cookie of this port.
        $session = app('session')->driver();

        if ($session->getName() !== $name) {
            $session->setName($name);
        }

        return $next($request);
    }
}
