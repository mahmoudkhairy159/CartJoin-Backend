<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Brand\App\Http\Controllers\Admin\BrandController;

/*
    |--------------------------------------------------------------------------
    | Admin API Routes — Brand Module
    |--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('admin-api.')->group(function () {

    // Brands routes
    Route::controller(BrandController::class)->prefix('brands')->name('brands.')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/export', 'exportBrands')->name('export');
        Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->whereNumber('id')->name('toggleIsActive');
    });
    Route::apiResource('brands', BrandController::class)->whereNumber('brand')->only(['index', 'show', 'store', 'update', 'destroy'])->names([
        'index' => 'admin-api.brands.index',
        'store' => 'admin-api.brands.store',
        'show' => 'admin-api.brands.show',
        'update' => 'admin-api.brands.update',
        'destroy' => 'admin-api.brands.destroy',
    ]);

});
