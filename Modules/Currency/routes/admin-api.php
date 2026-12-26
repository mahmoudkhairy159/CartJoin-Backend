<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Currency\App\Http\Controllers\Admin\CurrencyController;

/*
    |--------------------------------------------------------------------------
    | Admin API Routes
    |--------------------------------------------------------------------------
    |
    | Platform-admin management of the global currency catalog. This is the
    | ONLY write surface for currency rows.
    |
*/

Route::prefix('v1')->name('admin-api.')->group(function () {

    Route::controller(CurrencyController::class)->name('currencies.')->prefix('/currencies')->group(function () {
        Route::get('', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
        Route::post('/{id}/activate', 'activate')->whereNumber('id')->name('activate');
        Route::post('/{id}/deactivate', 'deactivate')->whereNumber('id')->name('deactivate');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

});
