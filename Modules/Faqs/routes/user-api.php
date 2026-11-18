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
    | Public storefront FAQ access. Auth enforced in the controller (user-api guard)
    | so the tenant can be resolved from the authenticated customer.
    | Results are scoped to active records of the resolved tenant only.
    |
*/

Route::prefix('v1')->name('user-api.')->group(function () {

    // FAQs routes
    Route::controller(FaqController::class)->prefix('faqs')->name('faqs.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
    });

    // FAQ Categories routes
    Route::controller(FaqCategoryController::class)->prefix('faq-categories')->name('faq-categories.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
    });

});
