<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Tax\App\Http\Controllers\Tenant\TaxController;

/*
    |--------------------------------------------------------------------------
    | Tenant API Routes — Tax Module
    |--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {

    // Taxes routes
    Route::controller(TaxController::class)->prefix('taxes')->name('taxes.')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->whereNumber('id')->name('toggleIsActive');
    });

    Route::apiResource('taxes', TaxController::class)->whereNumber('tax')->names([
        'index' => 'taxes.index',
        'store' => 'taxes.store',
        'show' => 'taxes.show',
        'update' => 'taxes.update',
        'destroy' => 'taxes.destroy',
    ]);

});
