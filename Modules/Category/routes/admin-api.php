<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Category\App\Http\Controllers\Admin\CategoryController;

/*
    |--------------------------------------------------------------------------
    | Admin API Routes — Category Module
    |--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('admin-api.')->group(function () {

    // Categories routes
    Route::controller(CategoryController::class)->prefix('category/categories')->name('categories.')->group(function () {
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/export', 'exportCategories')->name('export');
        Route::get('/tree', 'tree')->name('tree');
        Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->whereNumber('id')->name('toggleIsActive');
    });
    Route::apiResource('category/categories', CategoryController::class)->whereNumber('category')->only(['index', 'show', 'store', 'update', 'destroy'])->names([
        'index' => 'admin-api.categories.index',
        'store' => 'admin-api.categories.store',
        'show' => 'admin-api.categories.show',
        'update' => 'admin-api.categories.update',
        'destroy' => 'admin-api.categories.destroy',
    ]);

});
