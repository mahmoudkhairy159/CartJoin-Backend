<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\PriceList\App\Http\Controllers\Tenant\PriceListController;
use Modules\PriceList\App\Http\Controllers\Tenant\UserGroupController;

Route::prefix('v1')->name('tenant-api.')->group(function () {
    // User groups + nested membership
    Route::controller(UserGroupController::class)->name('user-groups.')->prefix('/user-groups')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');

        Route::get('/{id}/members', 'members')->name('members');
        Route::post('/{id}/members', 'addMembers')->name('members.store');
        Route::delete('/{id}/members/{user}', 'removeMember')->name('members.destroy');
    });

    // Price lists + nested items
    Route::controller(PriceListController::class)->name('price-lists.')->prefix('/price-lists')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');

        Route::get('/{id}/items', 'items')->name('items.index');
        Route::post('/{id}/items', 'syncItems')->name('items.sync');
        Route::delete('/{id}/items/{item}', 'deleteItem')->name('items.destroy');
    });
});
