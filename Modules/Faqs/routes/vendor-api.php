<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Faqs\App\Http\Controllers\Vendor\FaqCategoryController;
use Modules\Faqs\App\Http\Controllers\Vendor\FaqController;

/*
    |--------------------------------------------------------------------------
    | Vendor API Routes — Faqs Module
    |--------------------------------------------------------------------------
    |
    | Read-only access to FAQs of the vendor's resolved tenant.
    |
*/

Route::prefix('v1')->name('vendor-api.')->group(function () {

    // FAQs routes
    Route::controller(FaqController::class)->prefix('faqs')->name('faqs.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

    // FAQ Categories routes
    Route::controller(FaqCategoryController::class)->prefix('faq-categories')->name('faq-categories.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

});
