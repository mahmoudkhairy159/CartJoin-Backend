<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\PriceList\App\Http\Controllers\Tenant\PriceListController;
use Modules\PriceList\App\Http\Controllers\Tenant\PriceListVersionController;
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

    Route::controller(PriceListVersionController::class)->name('price-lists.')->prefix('/price-lists')->group(function () {
        Route::post('/drafts', 'create')->name('drafts.store');
        Route::get('/{id}/versions', 'index')->whereNumber('id')->name('versions.index');
        Route::get('/{id}/versions/options', 'options')->whereNumber('id')->name('versions.options');
        Route::post('/{id}/draft', 'open')->whereNumber('id')->name('draft.open');
        Route::put('/{id}/draft', 'update')->whereNumber('id')->name('draft.update');
        Route::get('/{id}/draft/items', 'items')->whereNumber('id')->name('draft.items.index');
        Route::post('/{id}/draft/items', 'sync')->whereNumber('id')->name('draft.items.sync');
        Route::delete('/{id}/draft/items/{item}', 'remove')->whereNumber(['id', 'item'])->name('draft.items.destroy');
        Route::post('/{id}/draft/publish', 'publish')->whereNumber('id')->name('draft.publish');
        Route::post('/{id}/versions/{version}/rollback', 'rollback')->whereNumber(['id', 'version'])->name('versions.rollback');
        Route::post('/{id}/versions/{version}/cancel', 'cancel')->whereNumber(['id', 'version'])->name('versions.cancel');
    });

    require __DIR__.'/tenant-csv.php';
    require __DIR__.'/tenant-contracts.php';
});
