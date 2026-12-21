<?php

use App\Http\Controllers\LicenseController;
use Illuminate\Support\Facades\Route;

/*
| The License page stays open when the license is missing, expired or
| revoked. Every other signed-in page goes through the license check in
| the web middleware (App\Http\Middleware\EnsureLicenseIsValid).
*/

Route::middleware(['auth', 'impersonation', 'active', 'session.timeout', 'password.changed'])->group(function () {
    Route::get('/license', [LicenseController::class, 'show'])->name('license.show');
    Route::post('/license', [LicenseController::class, 'activate'])
        ->middleware('throttle:10,1')
        ->name('license.activate');
    Route::post('/license/check', [LicenseController::class, 'check'])
        ->middleware('throttle:10,1')
        ->name('license.check');
});
