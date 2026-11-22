<?php

declare(strict_types=1);
use Illuminate\Support\Facades\Route;
use Modules\Subscription\App\Http\Controllers\Tenant\BillingNoticeSettingsController;
use Modules\Subscription\App\Http\Controllers\Tenant\OnboardingController;
use Modules\Subscription\App\Http\Controllers\Tenant\SubscriptionController as C;

Route::prefix('api/tenant/v1/subscription')->middleware('api')->name('tenant-api.subscription.')->controller(C::class)->group(function (): void {
    Route::get('', 'show')->name('show');
    Route::get('plans', 'plans')->name('plans');
    Route::post('enroll', 'enroll')->name('enroll');
    Route::post('quotes', 'quote')->name('quote');
    Route::post('changes', 'change')->name('change');
    Route::delete('changes/scheduled', 'cancelScheduledChange')->name('cancel-scheduled-change');
    Route::get('invoices', 'invoices')->name('invoices');
    Route::get('invoices/{id}', 'invoice')->name('invoice');
    Route::post('invoices/{id}/test-payment', 'testPayment')->name('test-payment');
    Route::post('invoices/{id}/payment-session', 'paymentSession')->whereNumber('id')->middleware('throttle:10,1')->name('payment-session');
    Route::put('cancellation', 'cancel')->name('cancel');
});

Route::get('api/tenant/v1/onboarding', [OnboardingController::class, 'show'])->middleware('api')->name('tenant-api.onboarding.show');
Route::post('api/tenant/v1/onboarding/launch', [OnboardingController::class, 'launch'])->middleware('api')->name('tenant-api.onboarding.launch');

Route::prefix('api/tenant/v1/subscription/notifications')->middleware('api')->name('tenant-api.subscription.notifications.')
    ->controller(BillingNoticeSettingsController::class)->group(function (): void {
        Route::get('', 'show')->name('show');
        Route::put('', 'update')->name('update');
        Route::post('email/challenge', 'challenge')->middleware('throttle:3,10')->name('email.challenge');
        Route::post('email/verify', 'verify')->middleware('throttle:10,10')->name('email.verify');
    });
