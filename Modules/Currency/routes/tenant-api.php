<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Currency\App\Http\Controllers\Tenant\CurrencyController;

/*
    |--------------------------------------------------------------------------
    | Tenant API Routes
    |--------------------------------------------------------------------------
    |
    | Tenant-admin read-only access to active currencies (for picking the
    | store's currency via tenant_settings.currency_id).
    |
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {

    Route::controller(CurrencyController::class)->name('currencies.')->prefix('/currencies')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

});
