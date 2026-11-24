<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Notification\App\Http\Controllers\NotificationCampaignController;

$registerCampaigns = static function (string $guard, string $permission): void {
    Route::controller(NotificationCampaignController::class)->middleware('auth:'.$guard)
        ->prefix('v1/notification-campaigns')->name($guard.'.notification-campaigns.')->group(function () use ($guard, $permission): void {
            Route::get('/', 'index')->name('index')->middleware($permission.':notification-campaigns.show');
            Route::post('/', 'store')->name('store')->middleware($permission.':notification-campaigns.manage');
            Route::post('/preview', 'preview')->name('preview')->middleware($permission.':notification-campaigns.manage');
            Route::post('/test', 'test')->name('test')->middleware([$permission.':notification-campaigns.send', 'throttle:10,1']);
            if ($guard === 'tenant-api') {
                Route::get('/segments', 'segments')->name('segments')->middleware($permission.':notification-campaigns.show');
                Route::post('/segments', 'storeSegment')->name('segments.store')->middleware($permission.':notification-campaigns.manage');
            }
            Route::get('/{id}', 'show')->whereNumber('id')->name('show')->middleware($permission.':notification-campaigns.show');
            Route::put('/{id}', 'update')->whereNumber('id')->name('update')->middleware($permission.':notification-campaigns.manage');
            Route::post('/{id}/send', 'send')->whereNumber('id')->name('send')->middleware($permission.':notification-campaigns.send');
            Route::post('/{id}/schedule', 'schedule')->whereNumber('id')->name('schedule')->middleware($permission.':notification-campaigns.send');
            Route::post('/{id}/cancel', 'cancel')->whereNumber('id')->name('cancel')->middleware($permission.':notification-campaigns.cancel');
        });
};
