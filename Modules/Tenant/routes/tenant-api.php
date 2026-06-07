<?php

use Illuminate\Support\Facades\Route;
use Modules\Tenant\App\Http\Controllers\Tenant\AuthController;
use Modules\Tenant\App\Http\Controllers\Tenant\ForgotPasswordController;
use Modules\Tenant\App\Http\Controllers\Tenant\PermissionsController;
use Modules\Tenant\App\Http\Controllers\Tenant\ResetPasswordController;
use Modules\Tenant\App\Http\Controllers\Tenant\TenantAdminController;
use Modules\Tenant\App\Http\Controllers\Tenant\TenantAdminNotificationSettingController;
use Modules\Tenant\App\Http\Controllers\Tenant\TenantBranchController;
use Modules\Tenant\App\Http\Controllers\Tenant\TenantContractController;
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
    // Auth routes
    Route::controller(AuthController::class)->name('auth.')->prefix('/auth')->group(function () {
        Route::post('/login', 'create')->name('login');
        Route::post('/logout', 'destroy')->name('logout');
        Route::post('/refresh-token', 'refresh')->name('refresh-token');
        Route::post('/update-info', 'update')->name('update-info');
        Route::get('/get-info', 'get')->name('get-info');
        Route::post('/update-fcm-token', 'setFcmToken')->name('setFcmToken');
        Route::get('/get-test-token', 'getTestToken')->name('getTestToken');
        Route::delete('/account', 'deleteAccount')->name('delete-account');
    });
    Route::post('/change-password', [AuthController::class, 'updatePassword'])->name('change-password');
    // Auth routes

    Route::controller(TenantAdminNotificationSettingController::class)->name('notificationSettings.')->prefix('tenant-admins/notification-settings')->group(function () {
        Route::get('/', 'get')->name('get');
        Route::post('/update', 'update')->name('update');
    });

    // Forgot Password
    Route::controller(ForgotPasswordController::class)->group(function () {
        Route::post('/forgot-password', 'forgot')->name('forgot-password');
        Route::post('/resend-otp-code', 'resendCode')->name('forgot-password.resend-otp-code');
    });
    // Forgot Password

    // Reset Password
    Route::controller(ResetPasswordController::class)->group(function () {
        Route::post('/reset-password', 'reset')->name('reset');
        Route::post('/verify-otp-code', 'verify')->name('verify');
    });
    // Reset Password

    // Tenants routes
    Route::controller(TenantController::class)->name('tenants.')->prefix('/me')->group(function () {
        Route::put('/', 'update')->name('update');
        Route::get('/', 'show')->name('show');
        Route::post('/update-working-hours', 'updateWorkingHours')->name('updateWorkingHours');
        Route::post('/update-owners', 'updateOwners')->name('updateOwners');
        Route::post('/vehicle-models', 'getVehicleModelsByRouteType')->name('getVehicleModelsByRouteType');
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

    // Tenant Contracts routes
    Route::controller(TenantContractController::class)->name('tenant-contracts.')->prefix('/tenant-contracts')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/{id}', 'show')->name('show');
    });
});
