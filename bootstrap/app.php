<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnforcePanelSession;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAdminIp;
use App\Http\Middleware\EnsureAdminPort;
use App\Http\Middleware\EnsureImpersonation;
use App\Http\Middleware\EnsureLicenseIsValid;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsReseller;
use App\Http\Middleware\EnsureUserPort;
use App\Http\Middleware\PanelUrl;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SeparatePanelSession;
use App\Http\Middleware\TrustPanelProxy;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('web')->group(base_path('routes/license.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => route('login'));

        // The proxy list and the public URL come from the config, so a
        // cached config keeps them.
        $middleware->prepend(PanelUrl::class);
        $middleware->prepend(TrustPanelProxy::class);
        $middleware->prepend(SeparatePanelSession::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->web(append: [AuthenticateSession::class, EnsureLicenseIsValid::class]);

        // phpMyAdmin reads this cookie as a plain PHP session id.
        $middleware->encryptCookies(except: ['SignonSession']);
        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'admin.port' => EnsureAdminPort::class,
            'admin.ip' => EnsureAdminIp::class,
            'user.port' => EnsureUserPort::class,
            'reseller' => EnsureUserIsReseller::class,
            'active' => EnsureAccountIsActive::class,
            'session.timeout' => EnforcePanelSession::class,
            'password.changed' => EnsurePasswordIsChanged::class,
            'impersonation' => EnsureImpersonation::class,
            'api.token' => AuthenticateApiToken::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
