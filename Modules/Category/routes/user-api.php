<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Category\App\Http\Controllers\User\CategoryController;

/*
    |--------------------------------------------------------------------------
    | User API Routes — Category Module
    |--------------------------------------------------------------------------
    |
    | Storefront read-only category browsing for authenticated customers.
    | Results are scoped to the customer's tenant and active records only.
    |
*/

Route::prefix('v1')->name('user-api.')->group(function () {

    Route::controller(CategoryController::class)->prefix('category/categories')->name('categories.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/tree', 'tree')->name('tree');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

});
