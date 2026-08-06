<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Dashboard\App\Http\Controllers\Admin\DashboardController;

Route::prefix('v1')->name('admin-api.')->group(function (): void {
    Route::get('dashboard/widgets/{key}', [DashboardController::class, 'show'])->name('dashboard.show');
});
