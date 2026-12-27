<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The preview proxy and other reverse proxies set X-Forwarded-* headers.
        // Trust them so links and forms use the public https address.
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'admin' => \App\Http\Middleware\EnsureAdmin::class,
            'api-key' => \App\Http\Middleware\AuthenticateApiKey::class,
        ]);

        $middleware->append(\App\Http\Middleware\NormalizeInternalUrls::class);

        // Polar webhooks are signed, not form posts.
        $middleware->validateCsrfTokens(except: ['webhooks/polar']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
