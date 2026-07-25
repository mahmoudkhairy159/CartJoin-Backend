<?php

use Illuminate\Support\Facades\Route;
use Modules\Core\App\Http\Controllers\Vendor\ColorController;
use Modules\Core\App\Http\Controllers\Vendor\CoreConfigController;
use Modules\Core\App\Http\Controllers\Vendor\PresignedUploadController;
use Modules\Core\App\Http\Controllers\Vendor\TagController;

/*
    |--------------------------------------------------------------------------
    | Vendor API Routes — Core Module
    |--------------------------------------------------------------------------
    | Vendor admins read platform-wide reference data (colors, tags, storefront
    | config) and generate presigned upload URLs for their own media. Guard:
    | vendor-api. Each route carries auth:vendor-api + a vendorPermission:<key>
    | check (Constitution Principle IV). Reads are platform-wide — Core's
    | reference entities are not tenant-scoped. No tenant-resolution middleware
    | (deferred to a separate platform-infra spec per 062-core-vendor-surface
    | Clarifications Q1).
    |
*/

Route::prefix('v1')->name('vendor-api.')->group(function () {

    // colors routes (read-only)
    Route::controller(ColorController::class)->name('colors.')->prefix('/colors')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
    });
    // colors routes

    // tags routes (read-only)
    Route::controller(TagController::class)->name('tags.')->prefix('/tags')->group(function () {
        Route::get('/', 'index')->name('index');
    });
    // tags routes

    // config routes (storefront: general + contacts only)
    Route::controller(CoreConfigController::class)->name('configs.')->prefix('/configs')->group(function () {
        Route::get('/', 'index')->name('index');
    });
    // config routes

    // presigned-upload routes
    Route::controller(PresignedUploadController::class)
        ->name('presigned-upload.')
        ->prefix('/presigned-upload')
        ->group(function () {
            Route::post('/', 'generate')->name('generate');
        });
    // presigned-upload routes

});
