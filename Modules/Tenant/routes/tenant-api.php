<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Tenant\App\Http\Controllers\Tenant\BranchStaffAccessController;
use Modules\Tenant\App\Http\Controllers\Tenant\TenantBranchController;
use Modules\Tenant\App\Http\Controllers\Tenant\TenantController;
use Modules\Tenant\App\Http\Controllers\Tenant\TenantDomainController;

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
    Route::prefix('domains')->name('domains.')->controller(TenantDomainController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
        Route::post('{id}/verify', 'verify')->whereNumber('id')->middleware('throttle:10,1')->name('verify');
        Route::put('{id}/primary', 'setPrimary')->whereNumber('id')->name('primary');
        Route::delete('{id}', 'revoke')->whereNumber('id')->name('revoke');
    });

    // Auth routes are now served by Modules/Auth (tenant-api.php)

    // Tenants routes
    Route::controller(TenantController::class)->name('tenants.')->prefix('/me')->group(function () {
        Route::put('/', 'update')->name('update');
        Route::get('/', 'show')->name('show');
        Route::get('/suspension-state', 'suspensionState')->name('suspension-state');
        Route::post('/update-working-hours', 'updateWorkingHours')->name('updateWorkingHours');
        Route::post('/update-owners', 'updateOwners')->name('updateOwners');
    });
    // Tenants routes

    // NOTE: the former `dealer-platform/tenants` + `{id}` routes were removed
    // (REQ-027-002). They pointed at `showOtherTenants`/`showOtherTenant`,
    // which never existed on TenantController — any request 500'd. The
    // "browse other tenants" capability is not a designed feature; if it is
    // ever wanted it should get its own spec (see specs/027-tenant-audit).

    // Tenant Branches routes
    Route::controller(TenantBranchController::class)->name('tenant-branches.')->prefix('/tenant-branches')->group(function () {
        Route::get('', 'index')->name('index');
        // NOTE: a `getByTenantId` route was removed here (review of
        // 027-tenant-audit) — it took an arbitrary {tenantId} path segment
        // and passed it straight to the repository with no check against the
        // authenticated tenant admin's own tenant_id, letting any tenant
        // admin read another tenant's branches. `index()` (scoped to the
        // acting tenant via indexFilters()) is the only supported way to
        // list own-tenant branches.
        Route::get('/{id}', 'show')->name('show');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::get('/{id}/removal-preview', 'removalPreview')->whereNumber('id')->name('removal-preview');
        Route::put('/{id}/lifecycle', 'transition')->whereNumber('id')->name('lifecycle');
    });

    Route::prefix('/tenant-branches/staff-access')->name('tenant-branches.staff-access.')
        ->middleware(['auth:tenant-api', 'tenantPermission:tenant-admins.assign-branches'])->group(function (): void {
            Route::get('/{staffId}', [BranchStaffAccessController::class, 'show'])->whereNumber('staffId')->name('show');
            Route::put('/{staffId}', [BranchStaffAccessController::class, 'update'])->whereNumber('staffId')->name('update');
        });

});
