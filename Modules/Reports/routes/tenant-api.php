<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Reports\App\Http\Controllers\Tenant\ReportController;

Route::prefix('v1')->name('tenant-api.')->group(function (): void {
    Route::get('reports/{type}', [ReportController::class, 'show'])->name('reports.show');
    Route::post('reports/{type}/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('reports/exports/{jobId}', [ReportController::class, 'exportStatus'])->name('reports.export-status');
});
