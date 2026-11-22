<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Review\App\Http\Controllers\Tenant\ReviewController;
use Modules\Review\App\Http\Controllers\Tenant\ReviewReminderController;
use Modules\Review\App\Http\Controllers\Tenant\ReviewReportController;

Route::prefix('v1/review-reminders')->name('tenant-api.review-reminders.')->middleware('auth:tenant-api')->group(function (): void {
    Route::get('', [ReviewReminderController::class, 'index'])->name('index')->middleware('tenantPermission:review-reminders.show');
    Route::get('{reminder}', [ReviewReminderController::class, 'show'])->whereNumber('reminder')->name('show')->middleware('tenantPermission:review-reminders.show');
    Route::post('{reminder}/retry', [ReviewReminderController::class, 'retry'])->whereNumber('reminder')->name('retry')->middleware('tenantPermission:review-reminders.retry');
});

/*
    |--------------------------------------------------------------------------
    | Tenant Admin API Routes
    |--------------------------------------------------------------------------
    |
    | Moderation (approve/reject/respond), per-tenant review_auto_approve
    | settings, and Q&A moderation. Auth + per-action permission middleware
    | are applied in the controller constructor.
    |
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {
    Route::middleware(['auth:tenant-api', 'tenantPermission:reviews.reject'])->group(function (): void {
        Route::get('review-reports', [ReviewReportController::class, 'index'])->name('review-reports.index');
        Route::put('review-reports/{report}/resolve', [ReviewReportController::class, 'resolve'])
            ->whereNumber('report')->name('review-reports.resolve');
    });
    Route::apiResource('reviews', ReviewController::class)
        ->only(['index', 'show'])
        ->names('reviews');

    Route::put('reviews/{review}/approve', [ReviewController::class, 'approve'])->name('reviews.approve');
    Route::put('reviews/{review}/reject', [ReviewController::class, 'reject'])->name('reviews.reject');
    Route::post('reviews/{review}/respond', [ReviewController::class, 'respond'])->name('reviews.respond');

    Route::get('review-settings', [ReviewController::class, 'settings'])->name('review-settings.show');
    Route::put('review-settings', [ReviewController::class, 'updateSettings'])->name('review-settings.update');

    Route::get('questions', [ReviewController::class, 'questionsIndex'])->name('questions.index');
    Route::get('questions/{question}', [ReviewController::class, 'showQuestion'])->name('questions.show');
    Route::put('questions/{question}/publish', [ReviewController::class, 'publishQuestion'])->name('questions.publish');
    Route::post('questions/{question}/answer', [ReviewController::class, 'answerQuestion'])->name('questions.answer');
});
