<?php

use Illuminate\Support\Facades\Route;
use Modules\Tenant\App\Http\Controllers\Admin\PermissionsController;
use Modules\Tenant\App\Http\Controllers\Admin\TenantAdminController;
use Modules\Tenant\App\Http\Controllers\Admin\TenantBranchController;
use Modules\Tenant\App\Http\Controllers\Admin\TenantContractController;
use Modules\Tenant\App\Http\Controllers\Admin\TenantController;
use Modules\Tenant\App\Http\Controllers\Admin\TenantRoleController;

Route::prefix('v1')->name('admin-api.')->group(function () {

    // Tenants routes
    Route::controller(TenantController::class)->name('tenants.')->prefix('/tenants')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/export', 'exportTenants')->name('export');
        Route::post('/import', 'importTenants')->name('import');
        Route::post('/import/validate', 'validateImportTenants')->name('import.validate');
        Route::put('/update-working-hours/{id}', 'updateWorkingHours')->name('updateWorkingHours');
        Route::put('/update-owners/{id}', 'updateOwners')->name('updateOwners');
        Route::post('/{id}/vehicle-models', 'getVehicleModelsByRouteType')->name('getVehicleModelsByRouteType');
        Route::put('/{id}/toggle-status', 'toggleStatus')->name('toggleStatus');
        Route::get('/{id}', 'show')->name('show');
    });
    // Tenants routes

    // Tenant Contracts routes
    Route::controller(TenantContractController::class)
        ->name('tenant-contracts.')
        ->prefix('/tenant-contracts')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
            Route::get('/tenant/{tenantId}', 'getByTenantId')->name('getByTenantId');
            Route::post('/', 'store')->name('store');
            Route::put('/{id}', 'update')->name('update');
            Route::delete('/{id}', 'destroy')->name('destroy');
            Route::get('/{id}', 'show')->name('show');
        });
    // Tenant Contracts routes

    // Tenant Admins routes
    Route::controller(TenantAdminController::class)->name('tenant-admins.')->prefix('/tenant-admins')->group(function () {
        Route::get('', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('tenant/{tenantId}', 'indexTenantAdmins')->name('indexTenantAdmins');
        Route::post('/export', 'exportTenantAdmins')->name('export');
        Route::post('/import', 'importTenantAdmins')->name('import');
        Route::post('/import/validate', 'validateImportTenantAdmins')->name('import.validate');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/{id}/deactivate', 'deactivateAdmin')->name('deactivate');
        Route::post('/{id}/restore-account', 'restoreTenantAdminAccount')->name('restore-account');
    });

    // Permissions routes
    Route::controller(PermissionsController::class)->name('tenant-permissions.')->prefix('/tenant-permissions')->group(function () {
        Route::get('/', 'index')->name('index');
    });
    // Permissions routes

    // Tenant Roles routes
    Route::controller(TenantRoleController::class)->name('tenant-roles.')->prefix('/tenant-roles')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/all', 'getAllWithoutPagination')->name('all');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });
    // Tenant Roles routes

    // Tenant Branches routes
    Route::controller(TenantBranchController::class)->name('tenant-branches.')->prefix('/tenant-branches')->group(function () {
        Route::get('', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('tenant/{tenantId}', 'getByTenantId')->name('getByTenantId');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/export', 'exportTenantBranches')->name('export');
    });

});
