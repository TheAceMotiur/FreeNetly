<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Some reverse proxies (local preview proxies, tunnels) forward requests with an
 * internal Host such as 10.x.x.x or 127.0.0.1. Laravel then builds links and
 * redirects with that internal address, which the visitor's browser cannot open.
 *
 * For internal hosts only, this middleware turns those URLs into root-relative
 * paths (for example "/login"). The browser resolves them against the public
 * address it already uses.
 */
class NormalizeInternalUrls
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $host = $request->getHost();

        if (! $this->isInternalHost($host)) {
            return $response;
        }

        $authority = $request->getHttpHost();

        if ($response instanceof RedirectResponse) {
            $target = $response->getTargetUrl();

            if ($relative = $this->toRelative($target, $authority)) {
                $response->setTargetUrl($relative);
            }

            return $response;
        }

        $contentType = (string) $response->headers->get('Content-Type', '');

        if (str_contains($contentType, 'text/html')) {
            $content = $response->getContent();

            if (is_string($content) && $content !== '') {
                $content = str_replace(
                    ['https://'.$authority, 'http://'.$authority, '//'.$authority],
                    '',
                    $content,
                );

                $response->setContent($content);
            }
        }

        return $response;
    }

    private function toRelative(string $url, string $authority): ?string
    {
        foreach (['https://'.$authority, 'http://'.$authority, '//'.$authority] as $prefix) {
            if (str_starts_with($url, $prefix)) {
                $path = substr($url, strlen($prefix));

                return $path === '' ? '/' : $path;
            }
        }

        return null;
    }

    private function isInternalHost(string $host): bool
    {
        $host = strtolower(trim($host, '[]'));

        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        // Private and reserved ranges (10.x, 192.168.x, 172.16-31.x, 127.x ...).
        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
}
