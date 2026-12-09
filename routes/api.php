<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PingController;
use App\Http\Controllers\Api\V1\PlanController;
use Illuminate\Support\Facades\Route;

/*
| Token API for a reseller, an administrator or a client. Send the token as
| "Authorization: Bearer <token>". The WHM-compatible calls live in
| routes/whm.php, outside this /api prefix.
*/
Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::middleware('api.token')->group(function (): void {
        Route::get('ping', PingController::class)->name('ping');
        Route::get('me', MeController::class)->name('me');
        Route::get('plans', PlanController::class)->name('plans.index');
    });

    Route::middleware('api.token:accounts:read')->group(function (): void {
        Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::get('accounts/{account}', [AccountController::class, 'show'])->name('accounts.show');
        Route::get('accounts/{account}/usage', [AccountController::class, 'usage'])->name('accounts.usage');
    });

    Route::middleware('api.token:accounts:write')->group(function (): void {
        Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
        Route::put('accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
        Route::delete('accounts/{account}', [AccountController::class, 'destroy'])->name('accounts.destroy');
        Route::post('accounts/{account}/suspend', [AccountController::class, 'suspend'])->name('accounts.suspend');
        Route::post('accounts/{account}/unsuspend', [AccountController::class, 'unsuspend'])->name('accounts.unsuspend');
        Route::post('accounts/{account}/password', [AccountController::class, 'password'])->name('accounts.password');
    });
});
