<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Webhook\App\Http\Controllers\Admin\WebhookController;

Route::prefix('v1')->name('admin-api.')->middleware('auth:admin-api')->group(function (): void {
    Route::controller(WebhookController::class)->prefix('webhooks')->name('webhooks.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/events', 'events')->name('events');
        Route::get('/delivery-metrics', 'metrics')->name('deliveries.metrics');
        Route::get('/deliveries', 'deliveries')->name('deliveries.index');
        Route::get('/{webhook}/deliveries/{delivery}', 'delivery')->whereNumber('webhook')->name('deliveries.show');
        Route::post('/{webhook}/block', 'block')->whereNumber('webhook')->name('block');
        Route::post('/{webhook}/unblock', 'unblock')->whereNumber('webhook')->name('unblock');
    });
});
