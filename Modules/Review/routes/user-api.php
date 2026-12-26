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
    Route::middleware('auth:user-api')->prefix('me/reviews')->group(function () {
        Route::get('/', [ReviewController::class, 'mine'])->name('reviews.mine');
        Route::get('eligible-items', [ReviewController::class, 'eligibleItems'])->name('reviews.eligible-items');
    });
    Route::prefix('products/{product}')->group(function () {
        // Public — no auth.
        Route::get('reviews', [ReviewController::class, 'publicIndex'])->whereNumber('product')->name('reviews.public-index');
        Route::get('reviews/summary', [ReviewController::class, 'summary'])->whereNumber('product')->name('reviews.summary');
        Route::get('questions', [ReviewController::class, 'publicQuestions'])->whereNumber('product')->name('questions.public-index');

        // Authenticated customer writes.
        Route::middleware('auth:user-api')->group(function () {
            Route::post('reviews', [ReviewController::class, 'store'])->middleware('throttle:10,1')->name('reviews.store');
            Route::put('reviews/{review}', [ReviewController::class, 'update'])->middleware('throttle:20,1')->name('reviews.update');
            Route::delete('reviews/{review}', [ReviewController::class, 'destroy'])->middleware('throttle:20,1')->name('reviews.destroy');
            Route::post('reviews/{review}/vote', [ReviewController::class, 'vote'])->middleware('throttle:20,1')->name('reviews.vote');
            Route::post('reviews/{review}/images', [ReviewController::class, 'uploadImage'])->middleware('throttle:10,1')->name('reviews.images.store');
            Route::delete('reviews/{review}/images/{image}', [ReviewController::class, 'removeImage'])
                ->whereNumber(['review', 'image'])->middleware('throttle:20,1')->name('reviews.images.destroy');
            Route::post('reviews/{review}/reports', [ReviewController::class, 'report'])
                ->whereNumber(['product', 'review'])->middleware('throttle:5,1')->name('reviews.reports.store');
            Route::post('questions', [ReviewController::class, 'askQuestion'])->name('questions.store');
        });
    });
});
