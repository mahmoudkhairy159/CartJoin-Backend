<?php

use Illuminate\Support\Facades\Route;
use Modules\Tenant\App\Http\Controllers\Tenant\TenantBranchController;
use Modules\Tenant\App\Http\Controllers\Tenant\TenantController;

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

    // Tenants routes
    Route::controller(TenantController::class)->name('tenants.')->prefix('/me')->group(function () {
        Route::put('/', 'update')->name('update');
        Route::get('/', 'show')->name('show');
        Route::post('/update-working-hours', 'updateWorkingHours')->name('updateWorkingHours');
        Route::post('/update-owners', 'updateOwners')->name('updateOwners');
    });
    // Tenants routes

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
