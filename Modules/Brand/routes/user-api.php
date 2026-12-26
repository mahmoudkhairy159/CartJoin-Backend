<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Brand\App\Http\Controllers\User\BrandController;

/*
    |--------------------------------------------------------------------------
    | User API Routes — Brand Module
    |--------------------------------------------------------------------------
    |
    | Storefront read-only brand browsing for authenticated customers.
    | Results are scoped to the customer's tenant and active records only.
    |
*/

Route::prefix('v1')->name('user-api.')->group(function () {

    // Brands routes
    Route::controller(BrandController::class)->prefix('brands')->name('brands.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

});
