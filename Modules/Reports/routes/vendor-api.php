<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Reports\App\Http\Controllers\CustomerCohortController;
use Modules\Reports\App\Http\Controllers\Vendor\ReportController;

Route::prefix('v1')->name('vendor-api.')->group(function (): void {
    $funnelGuard = 'vendor-api';
    $funnelPermission = 'vendorPermission';
    require __DIR__.'/shopping-funnel.php';
    $operationsGuard = 'vendor-api';
    $operationsPermission = 'vendorPermission';
    require __DIR__.'/order-operations.php';
    require __DIR__.'/export-operations.php';
    $lifecycleGuard = $operationsGuard;
    $lifecyclePermission = $operationsPermission;
    require __DIR__.'/merchant-lifecycle.php';
    $cohorts = CustomerCohortController::class;
    Route::get('reports/customer-cohorts', [$cohorts, 'show'])->defaults('cohort_guard', 'vendor-api')->middleware(['auth:vendor-api', 'vendorPermission:reports.show'])->name('reports.customer-cohorts.show');
    Route::post('reports/customer-cohorts/generate', [$cohorts, 'generate'])->defaults('cohort_guard', 'vendor-api')->middleware(['auth:vendor-api', 'vendorPermission:reports.generate'])->name('reports.customer-cohorts.generate');
    Route::get('reports/customer-cohorts/generations/{id}', [$cohorts, 'status'])->defaults('cohort_guard', 'vendor-api')->middleware(['auth:vendor-api', 'vendorPermission:reports.show'])->name('reports.customer-cohorts.status');
    Route::post('reports/customer-cohorts/export', [$cohorts, 'export'])->defaults('cohort_guard', 'vendor-api')->middleware(['auth:vendor-api', 'vendorPermission:reports.export'])->name('reports.customer-cohorts.export');
    Route::get('reports/exports/{jobId}/download', [ReportController::class, 'download'])->whereUuid('jobId')->middleware(['auth:vendor-api', 'vendorPermission:reports.export'])->name('reports.download');
    Route::get('reports/{type}', [ReportController::class, 'show'])->name('reports.show');
    Route::post('reports/{type}/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('reports/exports/{jobId}', [ReportController::class, 'exportStatus'])->name('reports.export-status');
});
