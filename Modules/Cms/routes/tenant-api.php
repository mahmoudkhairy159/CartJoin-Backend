<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Cms\App\Http\Controllers\Tenant\CmsPageController;
use Modules\Cms\App\Http\Controllers\Tenant\ContentBlockController;
use Modules\Cms\App\Http\Controllers\Tenant\NavigationMenuController;

/*
    |--------------------------------------------------------------------------
    | Tenant API Routes — Cms Module
    |--------------------------------------------------------------------------
    |
    | Full CRUD over the tenant's own pages, content blocks and navigation
    | menus, plus the page lifecycle transitions (REQ-043-001..003).
    | Auth and permission middleware are declared in the controllers.
    |
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {

    Route::prefix('cms')->group(function () {

        // CMS pages
        Route::controller(CmsPageController::class)->prefix('pages')->name('cms-pages.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->name('show');
            Route::put('/{id}', 'update')->name('update');
            Route::delete('/{id}', 'destroy')->name('destroy');

            // Lifecycle transitions
            Route::post('/{id}/publish', 'publish')->name('publish');
            Route::post('/{id}/archive', 'archive')->name('archive');
            Route::patch('/{id}/status', 'transition')->name('status');
        });

        // Content blocks
        Route::controller(ContentBlockController::class)->prefix('content-blocks')->name('content-blocks.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->name('show');
            Route::put('/{id}', 'update')->name('update');
            Route::delete('/{id}', 'destroy')->name('destroy');
            Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->name('toggleIsActive');
        });

        // Navigation menus
        Route::controller(NavigationMenuController::class)->prefix('navigation-menus')->name('navigation-menus.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->name('show');
            Route::put('/{id}', 'update')->name('update');
            Route::delete('/{id}', 'destroy')->name('destroy');
            Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->name('toggleIsActive');
        });

    });

});
