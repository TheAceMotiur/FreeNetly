<?php

use App\Http\Middleware\AccountGuard;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\BlockSandboxWrites;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\EnsureInstallerAccess;
use App\Http\Middleware\EnsureStackComponent;
use App\Http\Middleware\EnsureStackInstalled;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsReseller;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireTwoFactor;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware(['throttle:120,1', SubstituteBindings::class])
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware(['throttle:120,1', SubstituteBindings::class])
                ->group(base_path('routes/whm.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'installer.access' => EnsureInstallerAccess::class,
            'stack.component' => EnsureStackComponent::class,
            'admin' => EnsureUserIsAdmin::class,
            'reseller' => EnsureUserIsReseller::class,
            'active' => EnsureUserIsActive::class,
            'api.token' => AuthenticateApiToken::class,
            'api.idempotency' => EnsureIdempotency::class,
            'api.sandbox' => BlockSandboxWrites::class,
            'two-factor.policy' => RequireTwoFactor::class,
        ]);

        $middleware->web(append: [
            AccountGuard::class,
            HandleInertiaRequests::class,
            EnsureStackInstalled::class,
            RequireTwoFactor::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'json-api/*') || $request->expectsJson(),
        );
    })->create();
