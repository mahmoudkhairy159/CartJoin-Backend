<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Settings\App\Http\Controllers\SettingsHistoryController;
use Modules\Storefront\App\Http\Controllers\DiscoveryController;
use Modules\Storefront\App\Http\Controllers\ShoppingMeasurementController;
use Modules\Storefront\App\Http\Controllers\Tenant\StorefrontDesignController;
use Modules\Storefront\App\Http\Controllers\Tenant\StorefrontHomeConfigController;
use Modules\Storefront\App\Http\Controllers\Tenant\StorefrontSettingsController;

Route::prefix('v1/discovery')->name('tenant-api.discovery.')->middleware(['auth:tenant-api', 'tenantPermission:discovery.manage'])->group(function (): void {
    Route::get('', [DiscoveryController::class, 'workspace'])->name('show');
    Route::get('catalog', [DiscoveryController::class, 'catalog'])->name('catalog');
    Route::put('store', [DiscoveryController::class, 'store'])->name('store');
    Route::put('offers/{product}', [DiscoveryController::class, 'offer'])->whereNumber('product')->name('offers');
});

/*
    |--------------------------------------------------------------------------
    | Tenant Admin Routes — Storefront
    |--------------------------------------------------------------------------
    |
    | The acting tenant's OWN storefront settings and home-page layout. The
    | tenant is resolved from the JWT inside each controller action (never from
    | a route segment or body), so cross-tenant access is unrepresentable.
    |
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {
    Route::prefix('storefront')->name('storefront.')->group(function () {
        Route::prefix('measurement')->name('measurement.')->middleware(['auth:tenant-api', 'tenantPermission:storefront.settings.manage'])->group(function (): void {
            $controller = ShoppingMeasurementController::class;
            Route::get('policy', [$controller, 'policy'])->name('policy');
            Route::put('policy', [$controller, 'updatePolicy'])->name('update-policy');
        });
        Route::get('/settings', [StorefrontSettingsController::class, 'show'])->name('settings.show');
        Route::put('/settings', [StorefrontSettingsController::class, 'update'])->name('settings.update');
        Route::prefix('settings/history')->name('settings.history.')->middleware(['auth:tenant-api', 'tenantPermission:storefront.settings.manage'])->group(function (): void {
            Route::get('/', [SettingsHistoryController::class, 'index'])->defaults('settings_group', 'storefront')->name('index');
            Route::post('/{change}/restore', [SettingsHistoryController::class, 'restore'])->whereNumber('change')->defaults('settings_group', 'storefront')->name('restore');
        });

        Route::prefix('design')->name('design.')->middleware(['auth:tenant-api', 'tenantPermission:storefront.settings.manage'])->group(function (): void {
            Route::get('', [StorefrontDesignController::class, 'show'])->name('show');
            Route::put('', [StorefrontDesignController::class, 'update'])->name('update');
            Route::post('assets', [StorefrontDesignController::class, 'uploadAsset'])->name('assets.store');
            Route::post('publish', [StorefrontDesignController::class, 'publish'])->name('publish');
            Route::post('reset', [StorefrontDesignController::class, 'reset'])->name('reset');
            Route::get('revisions', [StorefrontDesignController::class, 'revisions'])->name('revisions');
            Route::post('revisions/{publication}/restore', [StorefrontDesignController::class, 'restore'])
                ->whereNumber('publication')->name('revisions.restore');
        });

        Route::get('/home-config', [StorefrontHomeConfigController::class, 'show'])->name('home-config.show');
        Route::put('/home-config', [StorefrontHomeConfigController::class, 'update'])->name('home-config.update');
        Route::get('/home-config/categories', [StorefrontHomeConfigController::class, 'categories'])->name('home-config.categories');
        Route::prefix('home-config')->name('home-config.')->controller(StorefrontHomeConfigController::class)->group(function (): void {
            Route::get('editor', 'editor')->name('editor');
            Route::put('draft', 'draft')->name('draft');
            Route::get('preview', 'preview')->name('preview');
            Route::post('publish', 'publish')->name('publish');
            Route::get('revisions', 'revisions')->name('revisions');
            Route::post('revisions/{publication}/restore', 'restore')->whereNumber('publication')->name('revisions.restore');
        });
    });
});
