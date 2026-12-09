<?php

namespace App\Http\Middleware;

use App\Services\InstallerAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstallerAccess
{
    /**
     * The installer rewrites every website, so it only opens from the server
     * itself or with the first-run token.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (app(InstallerAccess::class)->allows($request)) {
            return $next($request);
        }

        abort(403, 'The installer is locked. Open it from the server itself or append ?token=… (php artisan panel:installer-token).');
    }
}
