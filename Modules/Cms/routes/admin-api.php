<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Cms\App\Http\Controllers\Admin\CmsPageController;
use Modules\Cms\App\Http\Controllers\Admin\ContentBlockController;
use Modules\Cms\App\Http\Controllers\Admin\NavigationMenuController;

/*
    |--------------------------------------------------------------------------
    | Admin API Routes — Cms Module
    |--------------------------------------------------------------------------
    |
    | Platform moderation surface (REQ-043-005): cross-tenant reads plus a
    | moderate action per entity. There is deliberately no create/update/delete
    | here — CMS content is tenant-owned and the platform never authors it.
    |
*/

Route::prefix('v1')->name('admin-api.')->group(function () {

    Route::prefix('cms')->group(function () {

        // CMS pages
        Route::controller(CmsPageController::class)->prefix('pages')->name('cms-pages.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{id}', 'show')->name('show');
            Route::post('/{id}/moderate', 'moderate')->name('moderate');
        });

        // Content blocks
        Route::controller(ContentBlockController::class)->prefix('content-blocks')->name('content-blocks.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{id}', 'show')->name('show');
            Route::post('/{id}/moderate', 'moderate')->name('moderate');
        });

        // Navigation menus
        Route::controller(NavigationMenuController::class)->prefix('navigation-menus')->name('navigation-menus.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{id}', 'show')->name('show');
            Route::post('/{id}/moderate', 'moderate')->name('moderate');
        });

    });

});
