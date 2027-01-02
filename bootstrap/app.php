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
            'billing-client' => \App\Http\Middleware\AuthenticateBillingClient::class,
        ]);

        $middleware->append(\App\Http\Middleware\NormalizeInternalUrls::class);

        // Webhooks come from other servers, not from our forms. Polar signs its
        // payload; the inbound email webhook uses a secret in the URL.
        $middleware->validateCsrfTokens(except: ['webhooks/polar', 'webhooks/inbound-email/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
