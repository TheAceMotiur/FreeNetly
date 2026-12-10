<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\HostingController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PingController;
use App\Http\Controllers\Api\V1\PlanController;
use App\Http\Controllers\Api\V1\WebhookController;
use App\Http\Controllers\Api\WhmcsController;
use App\Http\Controllers\GitWebhookController;
use App\Services\ApiSurface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Token API for a reseller, an administrator or a client. Send the token as
| "Authorization: Bearer <token>". The WHM-compatible calls live in
| routes/whm.php, outside this /api prefix.
*/
Route::get('v1/openapi.json', fn (Request $request, ApiSurface $api) => response()->json($api->openapi()))->name('api.openapi');

Route::post('v1/hooks/git/{website}', [GitWebhookController::class, 'handle'])->name('api.hooks.git');
Route::post('v1/whmcs/{action}', [WhmcsController::class, 'handle'])->name('api.whmcs');

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::middleware(['api.token', 'api.idempotency', 'api.sandbox'])->group(function (): void {
        Route::get('ping', PingController::class)->name('ping');
        Route::get('me', MeController::class)->name('me');
        Route::get('plans', PlanController::class)->name('plans.index');
    });

    Route::middleware(['api.token:accounts:read', 'api.idempotency', 'api.sandbox'])->group(function (): void {
        Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::get('accounts/{account}', [AccountController::class, 'show'])->name('accounts.show');
        Route::get('accounts/{account}/usage', [AccountController::class, 'usage'])->name('accounts.usage');
        Route::get('websites', [HostingController::class, 'websites'])->name('websites.index');
        Route::get('websites/{website}', [HostingController::class, 'website'])->name('websites.show');
        Route::get('websites/{website}/dns', [HostingController::class, 'dns'])->name('websites.dns');
        Route::get('websites/{website}/ssl', [HostingController::class, 'ssl'])->name('websites.ssl');
        Route::get('websites/{website}/backups', [HostingController::class, 'backups'])->name('websites.backups');
        Route::get('mail', [HostingController::class, 'mail'])->name('mail.index');
        Route::get('webhooks', [WebhookController::class, 'index'])->name('webhooks.index');
        Route::get('events', fn (ApiSurface $api) => response()->json(['data' => $api->events()]))->name('events.index');
    });

    Route::middleware(['api.token:accounts:write', 'api.idempotency', 'api.sandbox'])->group(function (): void {
        Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
        Route::put('accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
        Route::delete('accounts/{account}', [AccountController::class, 'destroy'])->name('accounts.destroy');
        Route::post('accounts/{account}/suspend', [AccountController::class, 'suspend'])->name('accounts.suspend');
        Route::post('accounts/{account}/unsuspend', [AccountController::class, 'unsuspend'])->name('accounts.unsuspend');
        Route::post('accounts/{account}/password', [AccountController::class, 'password'])->name('accounts.password');
        Route::post('websites', [HostingController::class, 'storeWebsite'])->name('websites.store');
        Route::delete('websites/{website}', [HostingController::class, 'destroyWebsite'])->name('websites.destroy');
        Route::post('websites/{website}/dns', [HostingController::class, 'storeDns'])->name('websites.dns.store');
        Route::delete('websites/{website}/dns/{record}', [HostingController::class, 'destroyDns'])->name('websites.dns.destroy');
        Route::post('websites/{website}/ssl', [HostingController::class, 'requestSsl'])->name('websites.ssl.request');
        Route::post('websites/{website}/backups', [HostingController::class, 'storeBackup'])->name('websites.backups.store');
        Route::post('mail', [HostingController::class, 'storeMail'])->name('mail.store');
        Route::delete('mail/{mailAccount}', [HostingController::class, 'destroyMail'])->name('mail.destroy');
        Route::post('webhooks', [WebhookController::class, 'store'])->name('webhooks.store');
        Route::delete('webhooks/{webhook}', [WebhookController::class, 'destroy'])->name('webhooks.destroy');
    });
});
