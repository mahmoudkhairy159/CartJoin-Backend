<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Notification\App\Http\Controllers\User\MarketingUnsubscribeController;

Route::controller(MarketingUnsubscribeController::class)
    ->middleware(['signed', 'throttle:30,1'])
    ->prefix('notification-preferences/{tenant}/{recipient}/{fingerprint}')
    ->where(['tenant' => '[0-9]+', 'recipient' => '[0-9]+', 'fingerprint' => '[a-f0-9]{64}'])
    ->group(function (): void {
        Route::get('/', 'show')->name('notification.marketing.unsubscribe');
        Route::post('/', 'store');
    });
