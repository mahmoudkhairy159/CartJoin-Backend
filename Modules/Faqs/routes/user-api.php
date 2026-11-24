<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Faqs\App\Http\Controllers\User\FaqCategoryController;
use Modules\Faqs\App\Http\Controllers\User\FaqController;

/*
    |--------------------------------------------------------------------------
    | User (Storefront) API Routes — Faqs Module
    |--------------------------------------------------------------------------
    |
    | Guests and customers can browse the resolved tenant's published FAQs.
    |
*/

Route::prefix('v1')->name('user-api.')->group(function () {

    // FAQs routes
    Route::controller(FaqController::class)->prefix('faqs')->name('faqs.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::put('/{id}/helpfulness', 'saveHelpfulness')->whereNumber('id')
            ->middleware('throttle:20,1')->name('helpfulness');
    });

    // FAQ Categories routes
    Route::controller(FaqCategoryController::class)->prefix('faq-categories')->name('faq-categories.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

});
