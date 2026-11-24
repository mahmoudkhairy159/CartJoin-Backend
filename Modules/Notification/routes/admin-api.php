<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Notification\App\Http\Controllers\Admin\NotificationController;

Route::middleware(['auth:admin-api'])->prefix('v1')->name('admin-api.')->group(function () {
    Route::controller(NotificationController::class)->prefix('notifications')->name('notifications.')->group(function () {
        // Static segments are declared before the /{id} wildcard so they can
        // never be swallowed by it.
        Route::get('/statistics/overview', 'statistics')->name('statistics');
        Route::post('/mark-all-as-read', 'markAllAsRead')->name('mark-all-as-read');
        Route::post('/send-notification', 'sendNotification')->name('send-notification');

        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->name('show')->whereNumber('id');
        Route::put('/{id}', 'update')->name('update')->whereNumber('id');
        Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id');
        Route::post('/{id}/mark-as-read', 'markAsRead')->name('mark-as-read')->whereNumber('id');
        Route::post('/{id}/resend', 'reSendNotification')->name('resend')->whereNumber('id');
    });

    // The authenticated admin's own inbox.
    Route::controller(NotificationController::class)->name('notifications.')->prefix('me/notifications')->group(function () {
        Route::get('/', 'myIndex')->name('myIndex');
        Route::get('/unread-count', 'myUnreadCount')->name('myUnreadCount');
        Route::post('/{id}/dismiss', 'myDismiss')->name('myDismiss')->whereNumber('id');
        Route::post('/mark-all-as-read', 'myMarkAllAsRead')->name('myMarkAllAsRead');
        Route::post('/{id}/mark-as-read', 'myMarkAsRead')->name('myMarkAsRead')->whereNumber('id');
    });
});

require __DIR__.'/campaigns.php';
$registerCampaigns('admin-api', 'permission');
