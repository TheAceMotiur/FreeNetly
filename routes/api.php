<?php

use App\Http\Controllers\ApiController;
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
