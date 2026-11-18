<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Tenant\App\Http\Controllers\User\TenantBranchController;

Route::prefix('v1')->name('user-api.')->group(function () {
    // Tenant Branches routes — public storefront surface (BUG-001): no auth
    // required, no query selector accepted. The tenant is always resolved
    // from canonical storefront context (see ScopedByTenantRequest).
    Route::controller(TenantBranchController::class)->name('tenant-branches.')->prefix('/tenant-branches')->group(function () {
        Route::get('', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
    });
});
