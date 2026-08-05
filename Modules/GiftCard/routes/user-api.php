<?php

declare(strict_types=1);
use Illuminate\Support\Facades\Route;
use Modules\GiftCard\App\Http\Controllers\User\GiftCardController;

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function (): void {
    Route::prefix('gift-cards')->name('gift-cards.')->group(function (): void {
        Route::post('validate', [GiftCardController::class, 'validateCard'])->name('validate')->middleware('throttle:gift-card-proof');
        Route::post('claim', [GiftCardController::class, 'claim'])->name('claim')->middleware('throttle:gift-card-proof');
        Route::get('/', [GiftCardController::class, 'index'])->name('index');
        Route::get('{publicId}', [GiftCardController::class, 'show'])->name('show')->whereUuid('publicId');
    });
});
