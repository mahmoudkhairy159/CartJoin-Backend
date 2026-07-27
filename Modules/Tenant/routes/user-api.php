<?php

use Illuminate\Support\Facades\Route;
use Modules\Tenant\App\Http\Controllers\User\TenantBranchController;

Route::prefix('v1')->name('user-api.')->group(function () {
    // Tenant Branches routes
    Route::controller(TenantBranchController::class)->name('tenant-branches.')->prefix('/tenant-branches')->group(function () {
        Route::get('', 'index')->name('index');
        // NOTE: a `getByTenantId` route was removed here (review of
        // 027-tenant-audit) — it took the tenant identifier straight from the
        // path with none of ScopedByTenantRequest's validation (a nonexistent
        // or inactive tenant silently returned an empty list instead of
        // 422), duplicating `index()` with a weaker contract. `index()` with
        // a `tenant_id`/`code` query param is the only supported way to
        // browse a tenant's branches.
        Route::get('/{id}', 'show')->name('show');
    });
});
