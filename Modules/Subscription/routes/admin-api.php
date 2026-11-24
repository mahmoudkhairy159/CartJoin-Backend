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
    Route::get('subscription-plans/{id}', 'previewPlan')->whereNumber('id')->name('subscription-plans.preview');
    Route::put('subscription-plans/{id}', 'editDraft')->whereNumber('id')->name('subscription-plans.edit-draft');
    Route::post('subscription-plans/{id}/publish', 'publishDraft')->whereNumber('id')->name('subscription-plans.publish');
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
    Route::get('merchant-applications/offers', 'offers')->name('merchant-applications.offers');
    Route::post('merchant-applications/{id}/request-changes', 'requestCorrections')->whereNumber('id')->name('merchant-applications.request-changes');
    Route::post('merchant-applications/{id}/link-duplicate', 'linkDuplicate')->whereNumber('id')->name('merchant-applications.link-duplicate');
    Route::post('merchant-applications/{id}/claim', 'claimApplication')->whereNumber('id')->name('merchant-applications.claim');
    Route::get('merchant-applications/{id}/reviews', 'reviewHistory')->whereNumber('id')->name('merchant-applications.reviews');
    Route::post('merchant-applications/{id}/approve', 'approveApplication')->name('merchant-applications.approve');
    Route::post('merchant-applications/{id}/reject', 'rejectApplication')->name('merchant-applications.reject');
    Route::get('tenants/{tenantId}/onboarding', 'readiness')->name('onboarding.show');
});

Route::prefix('api/admin/v1/tenants/{tenantId}/subscription/notices')->middleware('api')->name('admin-api.subscription.notices.')
    ->controller(BillingNoticeController::class)->group(function (): void {
        Route::get('', 'index')->whereNumber('tenantId')->name('index');
        Route::post('{noticeId}/retry', 'retry')->whereNumber(['tenantId', 'noticeId'])->name('retry');
    });

Route::prefix('api/admin/v1/merchant-applications/{id}/documents')->middleware('api')
    ->whereNumber('id')->name('admin-api.merchant-applications.documents.')
    ->controller(\Modules\Subscription\App\Http\Controllers\ApplicationDocumentsController::class)->group(function (): void {
        Route::get('', 'reviewerDocuments')->name('list');
        Route::post('', 'requestDocument')->name('request');
        Route::get('{document}', 'download')->whereUuid('document')->name('download');
        Route::put('{document}/hold', 'hold')->whereUuid('document')->name('hold');
        Route::post('{document}/return', 'returnDocument')->whereUuid('document')->name('return');
        Route::post('{document}/verify', 'review')->whereUuid('document')->name('verify');
    });

Route::post('api/admin/v1/subscription-capacity-packs', [\Modules\Subscription\App\Http\Controllers\CapacityPackController::class, 'create'])
    ->middleware('api')->name('admin-api.subscription-capacity-packs.create');

Route::prefix('api/admin/v1/subscription-finance')->middleware('api')->name('admin-api.subscription-finance.')
    ->controller(\Modules\Subscription\App\Http\Controllers\Admin\SubscriptionFinanceController::class)->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::post('{tenantId}/invoices/{invoiceId}/refund-reviews', 'submit')->whereNumber(['tenantId', 'invoiceId'])->name('refund-submit');
        Route::post('{tenantId}/refund-reviews/{id}/approve', 'approve')->whereNumber(['tenantId', 'id'])->name('refund-approve');
    });
