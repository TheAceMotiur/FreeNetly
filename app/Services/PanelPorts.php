<?php

namespace App\Services;

use Illuminate\Http\Request;

/**
 * Builds URLs for the user panel and the admin panel.
 *
 * Each panel has its own port, so a link must carry the right port. When the
 * installer does not enforce ports (for example on a development machine),
 * every link stays on the current host.
 */
class PanelPorts
{
    public static function isAdminPort(Request $request): bool
    {
        return (int) $request->getPort() === (int) config('panel.admin_port');
    }

    public static function isUserPort(Request $request): bool
    {
        return (int) $request->getPort() === (int) config('panel.port');
    }

    public static function adminUrl(Request $request, string $path = '/'): string
    {
        return self::build($request, (int) config('panel.admin_port'), $path);
    }

    public static function userUrl(Request $request, string $path = '/'): string
    {
        return self::build($request, (int) config('panel.port'), $path);
    }

    public static function adminBase(Request $request): string
    {
        return config('panel.enforce_ports')
            ? rtrim(self::adminUrl($request), '/')
            : rtrim(url('/'), '/');
    }

    public static function userBase(Request $request): string
    {
        return config('panel.enforce_ports')
            ? rtrim(self::userUrl($request), '/')
            : rtrim(url('/'), '/');
    }

    private static function build(Request $request, int $port, string $path): string
    {
        if (! config('panel.enforce_ports')) {
            return rtrim($request->getSchemeAndHttpHost(), '/').'/'.ltrim($path, '/');
        }

        return 'https://'.$request->getHost().':'.$port.'/'.ltrim($path, '/');
    }
}
