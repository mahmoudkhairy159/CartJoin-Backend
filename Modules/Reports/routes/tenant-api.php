<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Reports\App\Http\Controllers\Tenant\BranchOperationsController;
use Modules\Reports\App\Http\Controllers\CustomerCohortController;
use Modules\Reports\App\Http\Controllers\Tenant\BannerPerformanceController;
use Modules\Reports\App\Http\Controllers\Tenant\ReportController;

Route::prefix('v1')->name('tenant-api.')->group(function (): void {
    $funnelGuard = 'tenant-api';
    Route::get('reports/branch-operations', BranchOperationsController::class)->middleware(['auth:tenant-api', 'tenantPermission:reports.show'])->name('reports.branch-operations');
    $funnelPermission = 'tenantPermission';
    require __DIR__.'/shopping-funnel.php';
    Route::get('reports/banner-performance', BannerPerformanceController::class)
        ->middleware(['auth:tenant-api', 'tenantPermission:reports.show'])->name('reports.banner-performance.show');
    $operationsGuard = 'tenant-api';
    $operationsPermission = 'tenantPermission';
    require __DIR__.'/order-operations.php';
    require __DIR__.'/export-operations.php';
    $lifecycleGuard = $operationsGuard;
    $lifecyclePermission = $operationsPermission;
    require __DIR__.'/merchant-lifecycle.php';
    $cohorts = CustomerCohortController::class;
    Route::get('reports/customer-cohorts', [$cohorts, 'show'])->defaults('cohort_guard', 'tenant-api')->middleware(['auth:tenant-api', 'tenantPermission:reports.show'])->name('reports.customer-cohorts.show');
    Route::post('reports/customer-cohorts/generate', [$cohorts, 'generate'])->defaults('cohort_guard', 'tenant-api')->middleware(['auth:tenant-api', 'tenantPermission:reports.generate'])->name('reports.customer-cohorts.generate');
    Route::get('reports/customer-cohorts/generations/{id}', [$cohorts, 'status'])->defaults('cohort_guard', 'tenant-api')->middleware(['auth:tenant-api', 'tenantPermission:reports.show'])->name('reports.customer-cohorts.status');
    Route::post('reports/customer-cohorts/export', [$cohorts, 'export'])->defaults('cohort_guard', 'tenant-api')->middleware(['auth:tenant-api', 'tenantPermission:reports.export'])->name('reports.customer-cohorts.export');
    Route::get('reports/exports/{jobId}/download', [ReportController::class, 'download'])->whereUuid('jobId')->middleware(['auth:tenant-api', 'tenantPermission:reports.export'])->name('reports.download');
    Route::get('reports/{type}', [ReportController::class, 'show'])->name('reports.show');
    Route::post('reports/{type}/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('reports/exports/{jobId}', [ReportController::class, 'exportStatus'])->name('reports.export-status');
});
