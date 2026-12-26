<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Faqs\App\Http\Controllers\Tenant\FaqCategoryController;
use Modules\Faqs\App\Http\Controllers\Tenant\FaqController;

/*
    |--------------------------------------------------------------------------
    | Tenant API Routes — Faqs Module
    |--------------------------------------------------------------------------
    |
    | Tenant admins manage their own tenant-scoped FAQs and FAQ categories.
    | Tenant identity is resolved from the authenticated tenant (tenant-api guard),
    | never from the request body.
    |
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {

    // FAQs routes
    Route::controller(FaqController::class)->prefix('faqs')->name('faqs.')->group(function () {
        Route::get('/{id}/preview', 'show')->whereNumber('id')->name('preview');
        Route::patch('/{id}/publication', 'setPublication')->whereNumber('id')->name('publication');
        Route::put('/reorder', 'reorder')->name('reorder');
        Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->whereNumber('id')->name('toggleIsActive');
    });
    Route::apiResource('faqs', FaqController::class)->whereNumber('faq')->only(['index', 'show', 'store', 'update', 'destroy'])->names([
        'index' => 'tenant-api.faqs.index',
        'store' => 'tenant-api.faqs.store',
        'show' => 'tenant-api.faqs.show',
        'update' => 'tenant-api.faqs.update',
        'destroy' => 'tenant-api.faqs.destroy',
    ]);

    // FAQ Categories routes
    Route::controller(FaqCategoryController::class)->prefix('faq-categories')->name('faq-categories.')->group(function () {
        Route::get('/{id}/preview', 'show')->whereNumber('id')->name('preview');
        Route::patch('/{id}/publication', 'setPublication')->whereNumber('id')->name('publication');
        Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->whereNumber('id')->name('toggleIsActive');
    });
    Route::apiResource('faq-categories', FaqCategoryController::class)->whereNumber('faq_category')->only(['index', 'show', 'store', 'update', 'destroy'])->names([
        'index' => 'tenant-api.faq-categories.index',
        'store' => 'tenant-api.faq-categories.store',
        'show' => 'tenant-api.faq-categories.show',
        'update' => 'tenant-api.faq-categories.update',
        'destroy' => 'tenant-api.faq-categories.destroy',
    ]);

});
