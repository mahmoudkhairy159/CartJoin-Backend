<?php

use Illuminate\Support\Facades\Route;
use Modules\Notification\App\Http\Controllers\User\NotificationController;

Route::prefix('v1')->name('user-api.')->group(function () {
    Route::prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {
        Route::middleware('auth:user-api')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{id}', 'show')->name('show');
            Route::post('/{id}/mark-as-read', 'markAsRead')->name('mark-as-read');
            Route::post('/mark-all-as-read', 'markAllAsRead')->name('mark-all-as-read');

            Route::get('/topics', 'topics')->name('topics');
            Route::get('/subscriptions', 'subscriptions')->name('subscriptions');
            Route::post('/topics/subscribe', 'subscribe')->name('topics.subscribe');
            Route::post('/topics/unsubscribe', 'unsubscribe')->name('topics.unsubscribe');
        });
    });
});
