<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Commission\App\Http\Controllers\Admin\CommissionAdjustmentController;
use Modules\Commission\App\Http\Controllers\Admin\CommissionController;

/*
|--------------------------------------------------------------------------
| Admin API Routes — Commission Module
|--------------------------------------------------------------------------
|
| Platform admins: cross-tenant read + permissioned cross-tenant adjustment
| + reporting. All cross-tenant actions require explicit platform
| permissions and are audit logged via the actor morph.
|
*/

Route::prefix('v1')->name('admin-api.')->middleware('auth:admin-api')->group(function () {
    Route::get('commissions', [CommissionController::class, 'index'])->name('commissions.index');
    Route::get('commissions/reports', [CommissionController::class, 'reports'])->name('commissions.reports');
    // Before the {commission} wildcard (which is numeric-constrained anyway).
    Route::get('commissions/list-dropdown', [CommissionController::class, 'listDropdown'])->name('commissions.listDropdown');
    Route::get('commissions/{commission}', [CommissionController::class, 'show'])
        ->whereNumber('commission')
        ->name('commissions.show');

    Route::get('commission-adjustments', [CommissionAdjustmentController::class, 'index'])->name('commission-adjustments.index');
    Route::post('commission-adjustments', [CommissionAdjustmentController::class, 'store'])->name('commission-adjustments.store');
});
