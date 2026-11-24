<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Search\App\Http\Controllers\Admin\SearchController;

/*
|--------------------------------------------------------------------------
| Admin Search Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('admin-api.')->middleware(['auth:admin-api'])->group(function () {
    Route::post('search/analytics/export', [SearchController::class, 'exportAnalytics'])->name('search.analytics.export');
    Route::get('search/analytics', [SearchController::class, 'analytics'])->name('search.analytics');
    Route::get('search/query-log', [SearchController::class, 'queryLog'])->name('search.query-log');
});
