<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Dashboard\App\Http\Controllers\Vendor\DashboardController;

Route::prefix('v1')->name('vendor-api.')->group(function (): void {
    Route::get('dashboard/widgets/{key}', [DashboardController::class, 'show'])->name('dashboard.show');
    // Additive aggregate — combines the five existing widget keys for one
    // `period` into a single response. The per-key endpoint above is
    // untouched and remains for granular refreshes.
    Route::get('dashboard/summary', [DashboardController::class, 'summary'])->name('dashboard.summary');
});
