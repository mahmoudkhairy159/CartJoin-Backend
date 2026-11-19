<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Reports\App\Http\Controllers\OrderOperationsController;

// Included inside each surface's existing v1/name group; the caller supplies its one guard/ACL middleware.
$controller = OrderOperationsController::class;
$base = 'reports/order-operations';
Route::get($base, [$controller, 'show'])->defaults('operations_guard', $operationsGuard)->middleware(['auth:'.$operationsGuard, $operationsPermission.':reports.show'])->name('reports.order-operations.show');
Route::post($base.'/generate', [$controller, 'generate'])->defaults('operations_guard', $operationsGuard)->middleware(['auth:'.$operationsGuard, $operationsPermission.':reports.generate'])->name('reports.order-operations.generate');
Route::get($base.'/generations/{id}', [$controller, 'status'])->whereUuid('id')->defaults('operations_guard', $operationsGuard)->middleware(['auth:'.$operationsGuard, $operationsPermission.':reports.show'])->name('reports.order-operations.status');
Route::post($base.'/export', [$controller, 'export'])->defaults('operations_guard', $operationsGuard)->middleware(['auth:'.$operationsGuard, $operationsPermission.':reports.export'])->name('reports.order-operations.export');
Route::get($base.'/exports/{id}', [$controller, 'exportStatus'])->whereUuid('id')->defaults('operations_guard', $operationsGuard)->middleware(['auth:'.$operationsGuard, $operationsPermission.':reports.export'])->name('reports.order-operations.export-status');
Route::get($base.'/exports/{id}/download', [$controller, 'download'])->whereUuid('id')->defaults('operations_guard', $operationsGuard)->middleware(['auth:'.$operationsGuard, $operationsPermission.':reports.export'])->name('reports.order-operations.download');
