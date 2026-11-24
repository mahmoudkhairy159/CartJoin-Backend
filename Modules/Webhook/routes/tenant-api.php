<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Webhook\App\Http\Controllers\Tenant\WebhookController;

Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')->group(function (): void {
    Route::controller(WebhookController::class)->prefix('webhooks')->name('webhooks.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/events', 'events')->name('events');
        Route::get('/reconciliation', 'reconciliation')->name('deliveries.reconciliation');
        Route::post('/', 'store')->name('store');
        Route::get('/{webhook}', 'show')->whereNumber('webhook')->name('show');
        Route::put('/{webhook}', 'update')->whereNumber('webhook')->name('update');
        Route::delete('/{webhook}', 'destroy')->whereNumber('webhook')->name('destroy');
        Route::post('/{webhook}/rotate-secret', 'rotateSecret')->whereNumber('webhook')->name('rotate-secret');
        Route::delete('/{webhook}/previous-secret', 'revokePreviousSecret')->whereNumber('webhook')->name('previous-secret.destroy');
        Route::post('/{webhook}/test', 'test')->whereNumber('webhook')->middleware('throttle:10,1')->name('test');
        Route::get('/{webhook}/delivery-metrics', 'metrics')->whereNumber('webhook')->name('deliveries.metrics');
        Route::get('/{webhook}/deliveries', 'deliveries')->whereNumber('webhook')->name('deliveries.index');
        Route::get('/{webhook}/deliveries/{delivery}', 'delivery')->whereNumber('webhook')->name('deliveries.show');
        Route::post('/{webhook}/deliveries/{delivery}/retry', 'retry')->whereNumber('webhook')->name('deliveries.retry');
    });
});
