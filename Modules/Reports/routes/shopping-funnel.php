<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Reports\App\Http\Controllers\ShoppingFunnelController;

// Included inside each surface's existing v1/name group; the caller supplies its one guard/ACL middleware.
$controller = ShoppingFunnelController::class;
$base = 'reports/shopping-funnel';
Route::get($base, [$controller, 'show'])->defaults('funnel_guard', $funnelGuard)->middleware(['auth:'.$funnelGuard, $funnelPermission.':reports.show'])->name('reports.shopping-funnel.show');
Route::post($base.'/generate', [$controller, 'generate'])->defaults('funnel_guard', $funnelGuard)->middleware(['auth:'.$funnelGuard, $funnelPermission.':reports.generate'])->name('reports.shopping-funnel.generate');
Route::get($base.'/generations/{id}', [$controller, 'status'])->whereUuid('id')->defaults('funnel_guard', $funnelGuard)->middleware(['auth:'.$funnelGuard, $funnelPermission.':reports.show'])->name('reports.shopping-funnel.status');
Route::post($base.'/export', [$controller, 'export'])->defaults('funnel_guard', $funnelGuard)->middleware(['auth:'.$funnelGuard, $funnelPermission.':reports.export'])->name('reports.shopping-funnel.export');
Route::get($base.'/exports/{id}', [$controller, 'exportStatus'])->whereUuid('id')->defaults('funnel_guard', $funnelGuard)->middleware(['auth:'.$funnelGuard, $funnelPermission.':reports.export'])->name('reports.shopping-funnel.export-status');
Route::get($base.'/exports/{id}/download', [$controller, 'download'])->whereUuid('id')->defaults('funnel_guard', $funnelGuard)->middleware(['auth:'.$funnelGuard, $funnelPermission.':reports.export'])->name('reports.shopping-funnel.download');
