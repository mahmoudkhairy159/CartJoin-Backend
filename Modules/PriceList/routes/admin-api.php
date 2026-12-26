<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\PriceList\App\Http\Controllers\Admin\PriceListController;
use Modules\PriceList\App\Http\Controllers\Admin\UserGroupController;

Route::prefix('v1')->name('admin-api.')->group(function () {
    // Admin surface: cross-tenant oversight (read-only).
    Route::controller(UserGroupController::class)->name('user-groups.')->prefix('/user-groups')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

    Route::controller(PriceListController::class)->name('price-lists.')->prefix('/price-lists')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::get('/{id}/items', 'items')->whereNumber('id')->name('items.index');
    });
});
