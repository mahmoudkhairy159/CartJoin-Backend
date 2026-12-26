<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Currency\App\Http\Controllers\Vendor\CurrencyController;

/*
    |--------------------------------------------------------------------------
    | Vendor API Routes
    |--------------------------------------------------------------------------
    |
    | Vendor-admin read-only access to active currencies (pricing/FX context).
    |
*/

Route::prefix('v1')->name('vendor-api.')->group(function () {

    Route::controller(CurrencyController::class)->name('currencies.')->prefix('/currencies')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

});
