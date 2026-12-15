<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Make every panel link use the public address.
 *
 * A tunnel or a proxy can rewrite the Host header, so the panel would build
 * links to the internal address. PANEL_PUBLIC_URL names the real address,
 * for example https://panel.example.com. The value is read at request time,
 * so a cached config keeps it.
 */
class PanelUrl
{
    public function handle(Request $request, Closure $next): Response
    {
        $public = rtrim(trim((string) config('panel.public_url', '')), '/');

        if ($public !== '') {
            URL::forceRootUrl($public);

            $scheme = parse_url($public, PHP_URL_SCHEME);

            if (is_string($scheme) && $scheme !== '') {
                URL::forceScheme($scheme);
            }
        } elseif (config('panel.force_https')) {
            URL::forceScheme('https');

            // A proxy that ends HTTPS knows the public address; APP_URL holds it.
            if (filled(config('app.url'))) {
                URL::forceRootUrl((string) config('app.url'));
            }
        }

        return $next($request);
    }
}
