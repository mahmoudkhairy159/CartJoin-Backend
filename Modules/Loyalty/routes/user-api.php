<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Loyalty\App\Http\Controllers\User\LoyaltyController;

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function (): void {
    Route::prefix('loyalty')->name('loyalty.')->group(function (): void {
        Route::get('/account', [LoyaltyController::class, 'account'])->name('account.show');
        Route::get('/transactions', [LoyaltyController::class, 'transactions'])->name('transactions.index');
        Route::get('/expiring-points', [LoyaltyController::class, 'expiringPoints'])->name('expiring-points.show');
    });
});
