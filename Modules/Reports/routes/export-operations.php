<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Reports\App\Http\Controllers\ReportExportOperationController;

Route::prefix('reports/export-operations')->name('reports.export-operations.')
    ->middleware(['auth:'.$operationsGuard, $operationsPermission.':reports.export'])
    ->group(function () use ($operationsGuard): void {
        Route::get('/', [ReportExportOperationController::class, 'index'])->defaults('operation_guard', $operationsGuard)->name('index');
        Route::get('/{id}', [ReportExportOperationController::class, 'show'])->whereUuid('id')->defaults('operation_guard', $operationsGuard)->name('show');
        Route::post('/{id}/{action}', [ReportExportOperationController::class, 'act'])->whereUuid('id')
            ->whereIn('action', ['retry', 'cancel'])->defaults('operation_guard', $operationsGuard)->name('act');
    });
