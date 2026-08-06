<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Review\App\Http\Controllers\User\ReviewController;

/*
    |--------------------------------------------------------------------------
    | User / Public API Routes
    |--------------------------------------------------------------------------
    |
    | Public storefront reads (approved reviews, summary, published questions)
    | work without auth; every write requires the user-api guard via the
    | controller.
    |
*/

Route::prefix('v1')->name('user-api.')->middleware('api')->group(function () {
    Route::prefix('products/{product}')->group(function () {
        // Public — no auth.
        Route::get('reviews', [ReviewController::class, 'publicIndex'])->name('reviews.public-index');
        Route::get('reviews/summary', [ReviewController::class, 'summary'])->name('reviews.summary');
        Route::get('questions', [ReviewController::class, 'publicQuestions'])->name('questions.public-index');

        // Authenticated customer writes.
        Route::middleware('auth:user-api')->group(function () {
            Route::post('reviews', [ReviewController::class, 'store'])->name('reviews.store');
            Route::put('reviews/{review}', [ReviewController::class, 'update'])->name('reviews.update');
            Route::delete('reviews/{review}', [ReviewController::class, 'destroy'])->name('reviews.destroy');
            Route::post('reviews/{review}/vote', [ReviewController::class, 'vote'])->name('reviews.vote');
            Route::post('reviews/{review}/images', [ReviewController::class, 'uploadImage'])->name('reviews.images.store');
            Route::post('questions', [ReviewController::class, 'askQuestion'])->name('questions.store');
        });
    });
});
