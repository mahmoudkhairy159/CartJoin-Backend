<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Brand\App\Http\Controllers\Tenant\BrandController;

/*
    |--------------------------------------------------------------------------
    | Tenant API Routes — Brand Module
    |--------------------------------------------------------------------------
    |
    | Tenant admins manage their own tenant-scoped brands.
    | Tenant identity is resolved from the authenticated tenant (tenant-api guard),
    | never from the request body.
    |
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {

    // Brands routes
    Route::controller(BrandController::class)->prefix('brands')->name('brands.')->group(function () {
        Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->whereNumber('id')->name('toggleIsActive');
    });
    Route::apiResource('brands', BrandController::class)->whereNumber('brand')->only(['index', 'show', 'store', 'update', 'destroy'])->names([
        'index' => 'tenant-api.brands.index',
        'store' => 'tenant-api.brands.store',
        'show' => 'tenant-api.brands.show',
        'update' => 'tenant-api.brands.update',
        'destroy' => 'tenant-api.brands.destroy',
    ]);

});
