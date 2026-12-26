<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\PriceList\App\Http\Controllers\Tenant\CustomerSegmentPreviewController;
use Modules\PriceList\App\Http\Controllers\Tenant\PriceListController;
use Modules\PriceList\App\Http\Controllers\Tenant\PriceListVersionController;
use Modules\PriceList\App\Http\Controllers\Tenant\UserGroupController;

Route::prefix('v1')->name('tenant-api.')->group(function () {
    Route::post('user-groups/segment-preview', CustomerSegmentPreviewController::class)
        ->middleware(['auth:tenant-api', 'tenantPermission:user_groups.manage_members', 'throttle:10,1'])
        ->name('user-groups.segment-preview');
    Route::controller(CustomerSegmentPreviewController::class)->prefix('user-groups/{id}/segment')
        ->name('user-groups.segment.')->where(['id' => '[0-9]+'])->middleware('auth:tenant-api')->group(function (): void {
            Route::get('/', 'show')->middleware('tenantPermission:user_groups.manage_members')->name('show');
            Route::post('/', 'publish')->middleware(['tenantPermission:user_groups.manage_members', 'tenantPermission:user_groups.update', 'throttle:5,1'])->name('publish');
            Route::post('refresh', 'refresh')->middleware(['tenantPermission:user_groups.update', 'throttle:5,1'])->name('refresh');
        });
    // User groups + nested membership
    Route::controller(UserGroupController::class)->name('user-groups.')->prefix('/user-groups')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
        Route::post('/{id}/archive', 'archive')->whereNumber('id')->name('archive');
        Route::get('/{id}/history', 'history')->whereNumber('id')->name('history');

        Route::get('/{id}/members', 'members')->whereNumber('id')->name('members');
        Route::post('/{id}/members', 'addMembers')->whereNumber('id')->name('members.store');
        Route::delete('/{id}/members/{user}', 'removeMember')->whereNumber(['id', 'user'])->name('members.destroy');
    });

    // Price lists + nested items
    Route::controller(PriceListController::class)->name('price-lists.')->prefix('/price-lists')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');

        Route::get('/{id}/items', 'items')->whereNumber('id')->name('items.index');
        Route::post('/{id}/items', 'syncItems')->whereNumber('id')->name('items.sync');
        Route::delete('/{id}/items/{item}', 'deleteItem')->whereNumber(['id', 'item'])->name('items.destroy');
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
