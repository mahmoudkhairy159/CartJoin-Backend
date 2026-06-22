<?php

use Illuminate\Support\Facades\Route;
use Modules\Tenant\App\Http\Controllers\User\TenantBranchController;

Route::prefix('v1')->name('user-api.')->group(function () {
    // Tenant Branches routes
    Route::controller(TenantBranchController::class)->name('tenant-branches.')->prefix('/tenant-branches')->group(function () {
        Route::get('', 'index')->name('index');
        Route::get('tenant/{tenantId}', 'getByTenantId')->name('getByTenantId');
        Route::get('/{id}', 'show')->name('show');
    });
});
