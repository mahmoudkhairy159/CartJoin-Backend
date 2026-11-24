<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Notification\App\Http\Controllers\Tenant\NotificationController;

Route::prefix('v1')->name('tenant-api.')->group(function () {
    Route::prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {
        Route::middleware('auth:tenant-api')->group(function () {
            // Static segments are declared before the /{id} wildcard so they can
            // never be swallowed by it.
            Route::get('/topics', 'topics')->name('topics');
            Route::get('/subscriptions', 'subscriptions')->name('subscriptions');
            Route::get('/unread-count', 'unreadCount')->name('unread-count');
            Route::post('/topics/subscribe', 'subscribe')->name('topics.subscribe');
            Route::post('/topics/unsubscribe', 'unsubscribe')->name('topics.unsubscribe');
            Route::post('/mark-all-as-read', 'markAllAsRead')->name('mark-all-as-read');

            Route::get('/', 'index')->name('index');
            Route::get('/{id}', 'show')->name('show')->whereNumber('id');
            Route::post('/{id}/mark-as-read', 'markAsRead')->name('mark-as-read')->whereNumber('id');
            Route::post('/{id}/dismiss', 'dismiss')->name('dismiss')->whereNumber('id');
        });
    });
});

require __DIR__.'/campaigns.php';
$registerCampaigns('tenant-api', 'tenantPermission');
