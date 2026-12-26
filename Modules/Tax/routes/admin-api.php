<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Tax\App\Http\Controllers\Admin\TaxController;

/*
    |--------------------------------------------------------------------------
    | Admin API Routes — Tax Module
    |--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('admin-api.')->group(function () {

    // Taxes routes
    Route::controller(TaxController::class)->prefix('taxes')->name('taxes.')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/export', 'exportTaxes')->name('export');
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
