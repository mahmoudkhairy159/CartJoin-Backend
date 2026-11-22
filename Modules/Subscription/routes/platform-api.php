<?php

declare(strict_types=1);
use Illuminate\Support\Facades\Route;
use Modules\Subscription\App\Http\Controllers\PaymobSubscriptionWebhookController;
use Modules\Subscription\App\Http\Controllers\Platform\ApplicationController;
use Modules\Subscription\App\Http\Controllers\Platform\MerchantOwnerSetupController;
use Modules\Subscription\App\Http\Controllers\Platform\PublicPlanController;

Route::prefix('api/platform/v1')->middleware(['api', 'throttle:60,1'])->name('platform-api.plans.')->group(function (): void {
    Route::get('plans', [PublicPlanController::class, 'index'])->name('index');
});

Route::post('api/platform/v1/merchant-applications', [ApplicationController::class, 'submit'])->middleware(['api', 'throttle:5,1'])->name('platform-api.merchant-applications.submit');

Route::post('api/platform/v1/merchant-applications/status', [ApplicationController::class, 'status'])->middleware(['api', 'throttle:10,1'])->name('platform-api.merchant-applications.status');

Route::post('api/webhooks/subscription-payments/paymob', PaymobSubscriptionWebhookController::class)
    ->middleware(['api', 'throttle:500,1'])->name('webhooks.subscription-payments.paymob');

Route::prefix('api/platform/v1/merchant-applications/owner-setup')->middleware('api')->name('platform-api.merchant-applications.owner-setup.')->group(function (): void {
    Route::post('challenge', [MerchantOwnerSetupController::class, 'challenge'])->middleware('throttle:5,1')->name('challenge');
    Route::post('complete', [MerchantOwnerSetupController::class, 'complete'])->middleware('throttle:10,1')->name('complete');
});
