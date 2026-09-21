<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Dashboard\App\Http\Controllers\Vendor\DashboardController;

Route::prefix('v1')->name('vendor-api.')->group(function (): void {
    Route::get('dashboard/widgets/{key}', [DashboardController::class, 'show'])->name('dashboard.show');
    // Additive aggregate — combines every vendor widget key (the five
    // counters plus the five composites: sales_trend, orders_by_status,
    // top_products, recent_orders, low_stock_items) for one `period` into a
    // single response. The per-key endpoint above is untouched and remains
    // for granular refreshes. Both reuse `dashboard.show` — no new ACL key.
    Route::get('dashboard/summary', [DashboardController::class, 'summary'])->name('dashboard.summary');
});
