<?php

declare(strict_types=1);
use Illuminate\Support\Facades\Route;
use Modules\Subscription\App\Http\Controllers\Admin\ApplicationController;
use Modules\Subscription\App\Http\Controllers\Admin\BillingNoticeController;
use Modules\Subscription\App\Http\Controllers\Admin\SubscriptionController as C;

Route::prefix('api/admin/v1')->middleware('api')->name('admin-api.')->controller(C::class)->group(function (): void {
    Route::get('subscription-plans', 'plans')->name('subscription-plans.index');
    Route::get('subscription-plans/features', 'featureCatalog')->name('subscription-plans.features');
    Route::post('subscription-plans', 'createPlan')->name('subscription-plans.store');
    Route::post('subscription-plans/{id}/retire', 'retirePlan')->name('subscription-plans.retire');
    Route::prefix('tenants/{tenantId}/subscription')->name('subscription.')->group(function (): void {
        Route::get('', 'show')->name('show');
        Route::post('enroll', 'enroll')->name('enroll');
        Route::post('quotes', 'quote')->name('quote');
        Route::post('changes', 'change')->name('change');
        Route::delete('changes/scheduled', 'cancelScheduledChange')->name('cancel-scheduled-change');
        Route::get('invoices', 'invoices')->name('invoices');
        Route::get('invoices/{id}', 'invoice')->name('invoice');
        Route::post('invoices/{id}/test-payment', 'testPayment')->name('test-payment');
        Route::post('invoices/{id}/reconcile', 'reconcile')->name('reconcile');
        Route::post('invoices/{id}/reconcile-payment', 'reconcilePayment')->whereNumber(['tenantId', 'id'])->name('reconcile-payment');
        Route::post('invoices/{id}/void', 'voidInvoice')->name('void');
        Route::put('cancellation', 'cancel')->name('cancel');
    });
});

Route::prefix('api/admin/v1')->middleware('api')->name('admin-api.')->controller(ApplicationController::class)->group(function (): void {
    Route::get('merchant-applications', 'index')->name('merchant-applications.index');
    Route::post('merchant-applications/{id}/approve', 'approveApplication')->name('merchant-applications.approve');
    Route::post('merchant-applications/{id}/reject', 'rejectApplication')->name('merchant-applications.reject');
    Route::get('tenants/{tenantId}/onboarding', 'readiness')->name('onboarding.show');
});

Route::prefix('api/admin/v1/tenants/{tenantId}/subscription/notices')->middleware('api')->name('admin-api.subscription.notices.')
    ->controller(BillingNoticeController::class)->group(function (): void {
        Route::get('', 'index')->whereNumber('tenantId')->name('index');
        Route::post('{noticeId}/retry', 'retry')->whereNumber(['tenantId', 'noticeId'])->name('retry');
    });
