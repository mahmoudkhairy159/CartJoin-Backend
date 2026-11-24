<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Settings\App\Http\Controllers\Tenant\StorefrontEarlyAccessController;

Route::prefix('v1')->name('tenant-api.')->middleware(['auth:tenant-api', 'tenantPermission:feature-policies.manage'])->group(function (): void {
    Route::get('storefront/early-access/catalog-quick-filters', [StorefrontEarlyAccessController::class, 'show'])->name('storefront.early-access.show');
    Route::put('storefront/early-access/catalog-quick-filters', [StorefrontEarlyAccessController::class, 'update'])->name('storefront.early-access.update');
});
