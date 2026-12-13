<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnforcePanelSession;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAdminIp;
use App\Http\Middleware\EnsureAdminPort;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserPort;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => route('login'));

        // phpMyAdmin reads this cookie as a plain PHP session id.
        $middleware->encryptCookies(except: ['SignonSession']);
        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'admin.port' => EnsureAdminPort::class,
            'admin.ip' => EnsureAdminIp::class,
            'user.port' => EnsureUserPort::class,
            'active' => EnsureAccountIsActive::class,
            'session.timeout' => EnforcePanelSession::class,
            'password.changed' => EnsurePasswordIsChanged::class,
            'api.token' => AuthenticateApiToken::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
