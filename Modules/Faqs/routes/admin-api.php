<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Faqs\App\Http\Controllers\Admin\FaqCategoryController;
use Modules\Faqs\App\Http\Controllers\Admin\FaqController;

/*
    |--------------------------------------------------------------------------
    | Admin API Routes — Faqs Module
    |--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('admin-api.')->group(function () {

    // FAQs routes
    Route::controller(FaqController::class)->prefix('faqs')->name('faqs.')->group(function () {
        Route::get('/{id}/preview', 'show')->whereNumber('id')->name('preview');
        Route::patch('/{id}/publication', 'setPublication')->whereNumber('id')->name('publication');
        Route::put('/reorder', 'reorder')->name('reorder');
        Route::get('/export', 'exportFaqs')->name('export');
        Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->whereNumber('id')->name('toggleIsActive');
    });
    Route::apiResource('faqs', FaqController::class)->whereNumber('faq')->only(['index', 'show', 'store', 'update', 'destroy'])->names([
        'index' => 'admin-api.faqs.index',
        'store' => 'admin-api.faqs.store',
        'show' => 'admin-api.faqs.show',
        'update' => 'admin-api.faqs.update',
        'destroy' => 'admin-api.faqs.destroy',
    ]);

    // FAQ Categories routes
    Route::controller(FaqCategoryController::class)->prefix('faq-categories')->name('faq-categories.')->group(function () {
        Route::get('/{id}/preview', 'show')->whereNumber('id')->name('preview');
        Route::patch('/{id}/publication', 'setPublication')->whereNumber('id')->name('publication');
        Route::get('/list-dropdown', 'listDropdown')->name('listDropdown');
        Route::get('/export', 'exportFaqCategories')->name('export');
        Route::patch('/{id}/toggle-is-active', 'toggleIsActive')->whereNumber('id')->name('toggleIsActive');
    });
    Route::apiResource('faq-categories', FaqCategoryController::class)->whereNumber('faq_category')->only(['index', 'show', 'store', 'update', 'destroy'])->names([
        'index' => 'admin-api.faq-categories.index',
        'store' => 'admin-api.faq-categories.store',
        'show' => 'admin-api.faq-categories.show',
        'update' => 'admin-api.faq-categories.update',
        'destroy' => 'admin-api.faq-categories.destroy',
    ]);

});
