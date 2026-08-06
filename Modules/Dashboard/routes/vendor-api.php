<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Dashboard\App\Http\Controllers\Vendor\DashboardController;

Route::prefix('v1')->name('vendor-api.')->group(function (): void {
    Route::get('dashboard/widgets/{key}', [DashboardController::class, 'show'])->name('dashboard.show');
});
