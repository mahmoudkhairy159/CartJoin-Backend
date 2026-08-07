<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Storefront\App\Http\Controllers\Admin\StorefrontSettingsController;

/*
    |--------------------------------------------------------------------------
    | Platform Admin Routes — Storefront
    |--------------------------------------------------------------------------
    |
    | Read-only oversight of any tenant's storefront settings. The tenant is
    | selected via the ?tenant_id= query param (sanctioned Principle-I
    | exception for the platform-admin surface, matching Banner/Settings).
    |
*/

Route::prefix('v1')->name('admin-api.')->group(function () {
    Route::prefix('storefront')->name('storefront.')->group(function () {
        Route::get('/settings', [StorefrontSettingsController::class, 'show'])->name('settings.show');
    });
});
