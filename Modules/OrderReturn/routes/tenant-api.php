<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\OrderReturn\App\Http\Controllers\Tenant\OrderReturnController;

/*
|--------------------------------------------------------------------------
| Tenant API Routes — OrderReturn Module
|--------------------------------------------------------------------------
|
| The tenant admin owns the return lifecycle. Tenant identity is resolved
| from the authenticated tenant-api claim, never the body.
|
| Per-action tenantPermission is declared both here and in the controller
| constructor so the check holds no matter how the action is reached.
|
*/

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function () {
    Route::get('returns', [OrderReturnController::class, 'index'])
        ->name('returns.index')
        ->middleware('tenantPermission:returns.show');

    Route::get('returns/{return}', [OrderReturnController::class, 'show'])
        ->whereNumber('return')
        ->name('returns.show')
        ->middleware('tenantPermission:returns.show');

    Route::put('returns/{return}', [OrderReturnController::class, 'update'])
        ->whereNumber('return')
        ->name('returns.update')
        ->middleware('tenantPermission:returns.update');

    Route::post('returns/{return}/approve', [OrderReturnController::class, 'approve'])
        ->whereNumber('return')
        ->name('returns.approve')
        ->middleware('tenantPermission:returns.approve');

    Route::post('returns/{return}/reject', [OrderReturnController::class, 'reject'])
        ->whereNumber('return')
        ->name('returns.reject')
        ->middleware('tenantPermission:returns.reject');

    Route::post('returns/{return}/mark-received', [OrderReturnController::class, 'markReceived'])
        ->whereNumber('return')
        ->name('returns.mark-received')
        ->middleware('tenantPermission:returns.mark_received');

    Route::post('returns/{return}/shipments/{shipment}/close-missing', [OrderReturnController::class, 'closeMissingShipment'])
        ->whereNumber(['return', 'shipment'])
        ->name('returns.shipments.close-missing')
        ->middleware('tenantPermission:returns.mark_received');

    Route::post('returns/{return}/cancel', [OrderReturnController::class, 'cancel'])
        ->whereNumber('return')
        ->name('returns.cancel')
        ->middleware('tenantPermission:returns.cancel');

    Route::post('returns/{return}/restock', [OrderReturnController::class, 'restock'])
        ->whereNumber('return')
        ->name('returns.restock')
        ->middleware('tenantPermission:returns.restock');

    Route::post('returns/{return}/refund', [OrderReturnController::class, 'refund'])
        ->whereNumber('return')
        ->name('returns.refund')
        ->middleware('tenantPermission:returns.refund');

    Route::post('returns/{return}/reconcile-refund', [OrderReturnController::class, 'reconcileRefund'])
        ->whereNumber('return')
        ->name('returns.reconcile-refund')
        ->middleware(['tenantPermission:returns.refund', 'tenantPermission:refunds.show']);

    Route::post('returns/{return}/exchange', [OrderReturnController::class, 'exchange'])
        ->whereNumber('return')
        ->name('returns.exchange')
        ->middleware('tenantPermission:returns.exchange');

    Route::get('return-policy', [OrderReturnController::class, 'policy'])
        ->name('returns.policy')
        ->middleware('tenantPermission:return_policy.manage');
});
