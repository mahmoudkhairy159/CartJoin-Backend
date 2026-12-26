<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Category\App\Http\Controllers\Vendor\CategoryController;

/*
    |--------------------------------------------------------------------------
    | Vendor API Routes — Category Module
    |--------------------------------------------------------------------------
    |
    | Read-only category catalog for authenticated vendor admins.
    | Results are scoped to the vendor's authenticated tenant and active records only.
    |
*/

Route::prefix('v1')->name('vendor-api.')->group(function () {

    Route::controller(CategoryController::class)->prefix('category/categories')->name('categories.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/tree', 'tree')->name('tree');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

});
