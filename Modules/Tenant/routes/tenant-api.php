<?php

use Illuminate\Support\Facades\Route;
use Modules\Tenant\App\Http\Controllers\Tenant\PermissionsController;
use Modules\Tenant\App\Http\Controllers\Tenant\TenantAdminController;
use Modules\Tenant\App\Http\Controllers\Tenant\TenantAdminNotificationSettingController;
use Modules\Tenant\App\Http\Controllers\Tenant\TenantBranchController;
use Modules\Tenant\App\Http\Controllers\Tenant\TenantController;
use Modules\Tenant\App\Http\Controllers\Tenant\TenantRoleController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {
    // Auth routes are now served by Modules/Auth (tenant-api.php)

    Route::controller(TenantAdminNotificationSettingController::class)->name('notificationSettings.')->prefix('tenant-admins/notification-settings')->group(function () {
        Route::get('/', 'get')->name('get');
        Route::post('/update', 'update')->name('update');
    });

    // Tenants routes
    Route::controller(TenantController::class)->name('tenants.')->prefix('/me')->group(function () {
        Route::put('/', 'update')->name('update');
        Route::get('/', 'show')->name('show');
        Route::post('/update-working-hours', 'updateWorkingHours')->name('updateWorkingHours');
        Route::post('/update-owners', 'updateOwners')->name('updateOwners');
    });
    // Tenants routes

    // Roles routes
    Route::controller(TenantRoleController::class)->name('roles.')->prefix('/tenant-roles')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/all', 'getAllWithoutPagination')->name('getAllWithoutPagination');
        Route::get('/{id}', 'show')->name('show');
    });
    // Roles routes

    // Tenant Admins routes
    Route::controller(TenantAdminController::class)->name('tenant-admins.')->prefix('/tenant-admins')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/{id}/deactivate', 'deactivateAdmin')->name('deactivate');
        Route::post('/export', 'exportTenantAdmins')->name('export');
        Route::post('/import', 'importTenantAdmins')->name('import');
        Route::post('/import/validate', 'validateImportTenantAdmins')->name('import.validate');
    });
    // Tenant Admins routes

    // Permissions routes
    Route::controller(PermissionsController::class)->name('permissions.')->prefix('/permissions')->group(function () {
        Route::get('/', 'index')->name('index');
    });
    // Permissions routes

    Route::controller(TenantController::class)->name('dealer-platform.')->prefix('/dealer-platform')->group(function () {
        Route::get('/tenants', 'showOtherTenants')->name('showOtherTenants');
        Route::get('/tenants/{id}', 'showOtherTenant')->name('showOtherTenant');
    });

    // Tenant Branches routes
    Route::controller(TenantBranchController::class)->name('tenant-branches.')->prefix('/tenant-branches')->group(function () {
        Route::get('', 'index')->name('index');
        Route::get('tenant/{tenantId}', 'getByTenantId')->name('getByTenantId');
        Route::get('/{id}', 'show')->name('show');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });


});
