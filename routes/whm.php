<?php

use App\Http\Controllers\Api\WhmController;
use Illuminate\Support\Facades\Route;

/*
| WHM API 1 compatible calls, so a WHMCS server can use the cPanel module.
| Header: Authorization: WHM <root or reseller username>:<api token>
*/
Route::middleware('api.token:whm')->prefix('json-api')->name('whm.')->group(function (): void {
    Route::match(['get', 'post'], 'version', [WhmController::class, 'version'])->name('version');
    Route::match(['get', 'post'], 'createacct', [WhmController::class, 'createacct'])->name('createacct');
    Route::match(['get', 'post'], 'suspendacct', [WhmController::class, 'suspendacct'])->name('suspendacct');
    Route::match(['get', 'post'], 'unsuspendacct', [WhmController::class, 'unsuspendacct'])->name('unsuspendacct');
    Route::match(['get', 'post'], 'removeacct', [WhmController::class, 'removeacct'])->name('removeacct');
    Route::match(['get', 'post'], 'changepackage', [WhmController::class, 'changepackage'])->name('changepackage');
    Route::match(['get', 'post'], 'passwd', [WhmController::class, 'passwd'])->name('passwd');
    Route::match(['get', 'post'], 'listaccts', [WhmController::class, 'listaccts'])->name('listaccts');
    Route::match(['get', 'post'], 'listpkgs', [WhmController::class, 'listpkgs'])->name('listpkgs');
    Route::match(['get', 'post'], 'accountsummary', [WhmController::class, 'accountsummary'])->name('accountsummary');
});
