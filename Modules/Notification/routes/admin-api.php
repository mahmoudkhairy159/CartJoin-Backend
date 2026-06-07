<?php

use Illuminate\Support\Facades\Route;
use Modules\Notification\App\Http\Controllers\Admin\NotificationController;

Route::middleware(['auth:admin-api'])->prefix('v1')->name('admin-api.')->group(function () {
    Route::controller(NotificationController::class)->prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');
        Route::post('/{id}/mark-as-read', 'markAsRead')->name('mark-as-read');
        Route::post('/mark-all-as-read', 'markAllAsRead')->name('mark-all-as-read');
        Route::get('/statistics/overview', 'statistics')->name('statistics');
        Route::post('/test', 'test')->name('test');
        Route::post('/send-notification', 'sendNotification')->name('send-notification');
        Route::post('/{id}/resend', 'reSendNotification')->name('resend');
    });

    // my notifications routes
    Route::controller(NotificationController::class)->name('notifications.')->prefix('me/notifications')->group(function () {
        Route::get('/', 'myIndex')->name('myIndex');
        Route::post('/{id}/mark-as-read', 'myMarkAsRead')->name('myMarkAsRead');
        Route::post('/mark-all-as-read', 'myMarkAllAsRead')->name('myMarkAllAsRead');
    });
    // my notifications routes
});
