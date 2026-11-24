<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Settings\App\Http\Controllers\Admin\FeatureFlagController;
use Modules\Settings\App\Http\Controllers\Admin\FeatureReleaseController;
use Modules\Settings\App\Http\Controllers\Admin\PlatformSettingController;
use Modules\Settings\App\Http\Controllers\Admin\TenantSettingController;
use Modules\Settings\App\Http\Controllers\SettingsHistoryController;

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
    Route::middleware('auth:admin-api')->group(function (): void {
        Route::get('settings/platform/history', [SettingsHistoryController::class, 'index'])->middleware('permission:settings.platform.show')->defaults('settings_group', 'platform')->name('platform-settings.history');
        Route::post('settings/platform/history/{change}/restore', [SettingsHistoryController::class, 'restore'])->whereNumber('change')->middleware('permission:settings.platform.manage')->defaults('settings_group', 'platform')->name('platform-settings.restore');
        Route::get('settings/tenants/{id}/history', [SettingsHistoryController::class, 'index'])->whereNumber('id')->middleware('permission:settings.tenant.show')->defaults('settings_group', 'tenant')->name('tenant-settings.history');
        Route::post('settings/tenants/{id}/history/{change}/restore', [SettingsHistoryController::class, 'restore'])->whereNumber(['id', 'change'])->middleware('permission:settings.tenant.manage')->defaults('settings_group', 'tenant')->name('tenant-settings.restore');
    });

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
            Route::put('/platform/{key}', 'updatePlatform')->name('platform.update');
            Route::put('/tenants/{tenantId}/{key}', 'updateTenant')->whereNumber('tenantId')->name('tenant.update');
            Route::put('/{key}', 'update')->name('update');
        });

    Route::controller(FeatureReleaseController::class)
        ->prefix('/settings/feature-releases')->name('feature-releases.')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{key}', 'show')->name('show');
            Route::put('/{key}', 'update')->name('update');
            Route::post('/{key}/preview', 'preview')->name('preview');
            Route::get('/{key}/history', 'history')->name('history');
            Route::get('/{key}/history/{entry}/preview', 'rollbackPreview')->whereNumber('entry')->name('history.preview');
            Route::post('/{key}/history/{entry}/restore', 'restore')->whereNumber('entry')->name('restore');
            Route::post('/{key}/complete', 'complete')->name('complete');
            Route::post('/{key}/emergency-disable', 'emergencyDisable')->name('emergency-disable');
            Route::post('/{key}/rollouts', 'draft')->name('rollouts.create');
            Route::put('/{key}/rollouts/{rollout}', 'draft')->whereNumber('rollout')->name('rollouts.update');
            Route::post('/{key}/rollouts/{rollout}/{action}', 'transition')->whereNumber('rollout')
                ->whereIn('action', ['submit', 'schedule', 'approve', 'pause', 'resume', 'advance', 'rollback', 'complete'])
                ->name('rollouts.transition');
        });

});
