<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Category\App\Http\Controllers\Tenant\CategoryController;

/*
    |--------------------------------------------------------------------------
    | Tenant API Routes — Category Module
    |--------------------------------------------------------------------------
    |
    | Tenant admins manage their own tenant-scoped categories.
    | Tenant identity is resolved from the authenticated tenant (tenant-api guard),
    | never from the request body.
    |
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {

    // Categories routes
    Route::controller(CategoryController::class)->prefix('category/categories')->name('categories.')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/tree', 'tree')->name('tree');
        Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->whereNumber('id')->name('toggleIsActive');
    });
    Route::apiResource('category/categories', CategoryController::class)->whereNumber('category')->only(['index', 'show', 'store', 'update', 'destroy'])->names([
        'index' => 'tenant-api.categories.index',
        'store' => 'tenant-api.categories.store',
        'show' => 'tenant-api.categories.show',
        'update' => 'tenant-api.categories.update',
        'destroy' => 'tenant-api.categories.destroy',
    ]);

});
