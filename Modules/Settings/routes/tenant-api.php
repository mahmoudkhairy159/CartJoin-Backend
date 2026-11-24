<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Settings\App\Http\Controllers\FeatureAccessController;
use Modules\Settings\App\Http\Controllers\SettingsHistoryController;
use Modules\Settings\App\Http\Controllers\Tenant\FeaturePolicyController;
use Modules\Settings\App\Http\Controllers\Tenant\SettingController;

/*
|--------------------------------------------------------------------------
| Settings — Tenant API (tenant-api guard)
|--------------------------------------------------------------------------
|
| No {id} segment by design: the acting tenant is resolved from the JWT, so
| there is no addressable "other tenant" on this surface (REQ-032-002).
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {
    Route::prefix('settings/history')->name('settings.history.')->middleware('auth:tenant-api')->group(function (): void {
        Route::get('/', [SettingsHistoryController::class, 'index'])->middleware('tenantPermission:settings.show')->defaults('settings_group', 'tenant')->name('index');
        Route::post('/{change}/restore', [SettingsHistoryController::class, 'restore'])->whereNumber('change')->middleware('tenantPermission:settings.manage')->defaults('settings_group', 'tenant')->name('restore');
    });

    Route::get('feature-access', [FeatureAccessController::class, 'tenant'])
        ->middleware('auth:tenant-api')->name('feature-access.show');

    Route::prefix('feature-policies')->name('feature-policies.')
        ->middleware(['auth:tenant-api', 'tenantPermission:feature-policies.manage'])
        ->controller(FeaturePolicyController::class)
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/history', 'history')->name('history');
            Route::put('/{feature}', 'update')->name('update');
            Route::get('/{feature}/subjects', 'subjects')->name('subjects.index');
            Route::put('/{feature}/subjects/{subject}', 'updateSubject')->whereNumber('subject')->name('subjects.update');
            Route::delete('/{feature}/subjects/{subject}', 'updateSubject')->whereNumber('subject')->name('subjects.destroy');
        });

    Route::controller(SettingController::class)
        ->name('settings.')
        ->prefix('/settings')
        ->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/currencies', 'currencyOptions')->name('currencies');
            Route::put('/', 'update')->name('update');
            // Export only — import is Admin-only, since it would otherwise
            // bypass the `tenant_writable` whitelist (REQ-032-009).
            Route::get('/export', 'export')->name('export');
        });

});
