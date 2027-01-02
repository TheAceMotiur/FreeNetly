<?php

use App\Http\Controllers\ApiController;
use App\Http\Controllers\BillingApiController;
use Illuminate\Support\Facades\Route;

// Customer API. Send the key in "Authorization: Bearer onl_..." or X-API-Key.
Route::middleware(['api-key', 'throttle:60,1'])->prefix('v1')->name('api.')->group(function () {
    Route::get('/me', [ApiController::class, 'me'])->name('me');
    Route::get('/domains', [ApiController::class, 'domains'])->name('domains');
    Route::get('/invoices', [ApiController::class, 'invoices'])->name('invoices');
    Route::get('/hosting-accounts', [ApiController::class, 'hostingAccounts'])->name('hosting-accounts');
    Route::get('/orders', [ApiController::class, 'orders'])->name('orders');
    Route::get('/tickets', [ApiController::class, 'tickets'])->name('tickets');
});

// Shared billing core for other apps, such as OneNetly Billing. Send the
// shared key in "Authorization: Bearer fnb_..." or X-Billing-Key.
Route::middleware(['billing-client', 'throttle:120,1'])->prefix('v1/billing')->name('billing.')->group(function () {
    Route::get('/ping', [BillingApiController::class, 'ping'])->name('ping');
    Route::get('/invoices', [BillingApiController::class, 'index'])->name('invoices.index');
    Route::post('/invoices', [BillingApiController::class, 'store'])->name('invoices.store');
    Route::get('/invoices/{invoice}', [BillingApiController::class, 'show'])->name('invoices.show');
    Route::post('/invoices/{invoice}/paid', [BillingApiController::class, 'markPaid'])->name('invoices.paid');
    Route::post('/invoices/{invoice}/checkout', [BillingApiController::class, 'checkout'])->name('invoices.checkout');
    Route::post('/invoices/{invoice}/cancel', [BillingApiController::class, 'cancel'])->name('invoices.cancel');
});
