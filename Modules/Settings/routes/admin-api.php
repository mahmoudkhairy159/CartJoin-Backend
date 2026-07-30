<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Settings\App\Http\Controllers\Admin\FeatureFlagController;
use Modules\Settings\App\Http\Controllers\Admin\PlatformSettingController;
use Modules\Settings\App\Http\Controllers\Admin\TenantSettingController;

/*
|--------------------------------------------------------------------------
| Settings — Admin API (admin-api guard)
|--------------------------------------------------------------------------
|
| Route names follow `<surface>-api.<entity>.<action>`; every action is gated
| by both `auth:admin-api` and a `permission:` key declared in
| Modules/Settings/config/acl.php.
*/

Route::prefix('v1')->name('admin-api.')->group(function () {

    Route::controller(PlatformSettingController::class)
        ->name('platform-settings.')
        ->prefix('/settings/platform')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::put('/', 'update')->name('update');
        });

    Route::controller(TenantSettingController::class)
        ->name('tenant-settings.')
        ->prefix('/settings/tenants')
        ->group(function () {
            Route::get('/{id}', 'show')->whereNumber('id')->name('show');
            Route::put('/{id}', 'update')->whereNumber('id')->name('update');
            // Onboarding: snapshot a tenant's settings, or apply a snapshot /
            // clone another tenant onto this one (REQ-032-009).
            Route::get('/{id}/export', 'export')->whereNumber('id')->name('export');
            Route::post('/{id}/import', 'import')->whereNumber('id')->name('import');
        });

    Route::controller(FeatureFlagController::class)
        ->name('feature-flags.')
        ->prefix('/settings/feature-flags')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::put('/{key}', 'update')->name('update');
        });

});
