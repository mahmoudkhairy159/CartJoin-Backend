<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Review\App\Http\Controllers\Admin\ReviewController;

/*
    |--------------------------------------------------------------------------
    | Platform Admin API Routes
    |--------------------------------------------------------------------------
    |
    | Cross-tenant abuse-pattern oversight and platform-level takedown (hide).
    | Auth + permission middleware are applied in the controller constructor.
    |
*/

Route::prefix('v1')->name('admin-api.')->group(function () {
    Route::get('reviews', [ReviewController::class, 'index'])->name('reviews.index');
    Route::get('reviews/{review}', [ReviewController::class, 'show'])->name('reviews.show');
    Route::delete('reviews/{review}', [ReviewController::class, 'destroy'])->name('reviews.destroy');
    Route::post('reviews/{review}/restore', [ReviewController::class, 'restore'])->whereNumber('review')->name('reviews.restore');
});
