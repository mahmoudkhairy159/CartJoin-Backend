<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Tenant\App\Http\Controllers\Admin\TenantBranchController;
use Modules\Tenant\App\Http\Controllers\Admin\TenantController;
use Modules\Tenant\App\Http\Controllers\Admin\TenantSupportSessionController;

Route::prefix('v1')->name('admin-api.')->group(function () {
    Route::prefix('/tenants/{tenantId}/support-sessions')->where(['tenantId' => '[0-9]+'])->name('tenants.support-sessions.')
        ->middleware(['auth:admin-api', 'permission:tenants.support-access', 'throttle:30,1'])
        ->controller(TenantSupportSessionController::class)->group(function (): void {
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->whereUuid('id')->name('show');
            Route::delete('/{id}', 'destroy')->whereUuid('id')->name('destroy');
        });

    // Tenants routes
    Route::controller(TenantController::class)->name('tenants.')->prefix('/tenants')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        // Export/Import routes (PERF-001: queued jobs, poll for status/download)
        Route::post('/export', 'exportTenants')->name('export');
        Route::get('/export/{job}/status', 'exportTenantsStatus')->name('export.status');
        Route::get('/export/{job}/download', 'downloadExportedTenants')->name('export.download');
        Route::post('/import', 'importTenants')->name('import');
        Route::post('/import/validate', 'validateImportTenants')->name('import.validate');
        Route::get('/import/validate/{job}/status', 'importPreviewStatus')->name('import.validate.status');
        Route::put('/update-working-hours/{id}', 'updateWorkingHours')->name('updateWorkingHours');
        Route::put('/update-owners/{id}', 'updateOwners')->name('updateOwners');
        Route::put('/{id}/toggle-is-active', 'toggleIsActive')->name('toggleIsActive');
        Route::get('/{id}/lifecycle', 'lifecycleState')->whereNumber('id')->name('lifecycle.show');
        Route::post('/{id}/lifecycle', 'changeLifecycle')->whereNumber('id')->name('lifecycle.change');
        Route::get('/{id}/deletion-preview', 'deletionPreview')->whereNumber('id')->name('deletion-preview');
        Route::get('/{id}', 'show')->name('show');
    });
    // Tenants routes

    // Tenant Branches routes
    Route::controller(TenantBranchController::class)->name('tenant-branches.')->prefix('/tenant-branches')->group(function () {
        Route::get('', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('tenant/{tenantId}', 'getByTenantId')->name('getByTenantId');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::get('/{id}/removal-preview', 'removalPreview')->whereNumber('id')->name('removal-preview');
        Route::put('/{id}/lifecycle', 'transition')->whereNumber('id')->name('lifecycle');
        // Export/Import routes (PERF-001: queued jobs, poll for status/download)
        Route::post('/export', 'export')->name('export');
        Route::get('/export/{job}/status', 'exportStatus')->name('export.status');
        Route::get('/export/{job}/download', 'downloadExported')->name('export.download');
        Route::post('/import', 'importTenantBranches')->name('import');
        Route::post('/import/validate', 'validateImportTenantBranches')->name('import.validate');
        Route::get('/import/validate/{job}/status', 'importPreviewStatus')->name('import.validate.status');
    });

});
