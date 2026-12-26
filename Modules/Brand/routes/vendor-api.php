<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Brand\App\Http\Controllers\Vendor\BrandController;

/*
    |--------------------------------------------------------------------------
    | Vendor API Routes — Brand Module
    |--------------------------------------------------------------------------
    |
    | Read-only brand browsing for authenticated vendor admins.
    | Results are scoped to the vendor's tenant and active records only.
    |
*/

Route::prefix('v1')->name('vendor-api.')->group(function () {

    // Brands routes
    Route::controller(BrandController::class)->prefix('brands')->name('brands.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

});
