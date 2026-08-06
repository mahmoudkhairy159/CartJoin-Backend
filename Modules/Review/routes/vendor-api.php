<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Review\App\Http\Controllers\Vendor\ProductAnswerController;
use Modules\Review\App\Http\Controllers\Vendor\ReviewResponseController;

/*
    |--------------------------------------------------------------------------
    | Vendor Admin API Routes
    |--------------------------------------------------------------------------
    |
    | Vendor dual-scoped reads + one public reply per review on own products,
    | and answering questions on own products. Auth + ResolveVendorTenant
    | middleware are applied in the RouteServiceProvider group + the
    | controller. Wrong-vendor access returns 404, never 403.
    |
*/

Route::prefix('v1')->name('vendor-api.')->middleware('auth:vendor-api')->group(function () {
    Route::get('reviews', [ReviewResponseController::class, 'index'])->name('reviews.index');
    Route::get('reviews/{review}', [ReviewResponseController::class, 'show'])->name('reviews.show');
    Route::post('reviews/{review}/respond', [ReviewResponseController::class, 'respond'])->name('reviews.respond');

    Route::post('questions/{question}/answer', [ProductAnswerController::class, 'answer'])->name('questions.answer');
});
