<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Cart\App\Http\Controllers\Tenant\CartRecoveryController;

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function (): void {
    Route::get('cart-recovery', [CartRecoveryController::class, 'index'])->name('cart-recovery.index')->middleware('tenantPermission:cart-recovery.show');
    Route::post('cart-recovery/{work}/retry', [CartRecoveryController::class, 'retry'])->whereNumber('work')->name('cart-recovery.retry')->middleware('tenantPermission:cart-recovery.retry');
});
