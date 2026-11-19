<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Reports\App\Http\Controllers\MerchantLifecycleController;

// Included inside each surface's existing v1/name group; the caller supplies its one guard/ACL middleware.
$controller = MerchantLifecycleController::class;
$base = 'reports/merchant-lifecycle';
Route::get($base, [$controller, 'show'])->defaults('lifecycle_guard', $lifecycleGuard)->middleware(['auth:'.$lifecycleGuard, $lifecyclePermission.':reports.show'])->name('reports.merchant-lifecycle.show');
Route::post($base.'/generate', [$controller, 'generate'])->defaults('lifecycle_guard', $lifecycleGuard)->middleware(['auth:'.$lifecycleGuard, $lifecyclePermission.':reports.generate'])->name('reports.merchant-lifecycle.generate');
Route::get($base.'/generations/{id}', [$controller, 'status'])->whereUuid('id')->defaults('lifecycle_guard', $lifecycleGuard)->middleware(['auth:'.$lifecycleGuard, $lifecyclePermission.':reports.show'])->name('reports.merchant-lifecycle.status');
Route::post($base.'/export', [$controller, 'export'])->defaults('lifecycle_guard', $lifecycleGuard)->middleware(['auth:'.$lifecycleGuard, $lifecyclePermission.':reports.export'])->name('reports.merchant-lifecycle.export');
Route::get($base.'/exports/{id}', [$controller, 'exportStatus'])->whereUuid('id')->defaults('lifecycle_guard', $lifecycleGuard)->middleware(['auth:'.$lifecycleGuard, $lifecyclePermission.':reports.export'])->name('reports.merchant-lifecycle.export-status');
Route::get($base.'/exports/{id}/download', [$controller, 'download'])->whereUuid('id')->defaults('lifecycle_guard', $lifecycleGuard)->middleware(['auth:'.$lifecycleGuard, $lifecyclePermission.':reports.export'])->name('reports.merchant-lifecycle.download');
