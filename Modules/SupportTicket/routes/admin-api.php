<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\SupportTicket\App\Http\Controllers\Admin\SupportTicketController;

/*
    |--------------------------------------------------------------------------
    | Admin API Routes — SupportTicket Module
    |--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('admin-api.')->group(function () {

    Route::controller(SupportTicketController::class)
        ->prefix('support-tickets')
        ->name('support-tickets.')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/export', 'export')->name('export');
            Route::get('/{id}', 'show')->name('show')->whereNumber('id');
            Route::put('/{id}/read', 'markRead')->name('read')->whereNumber('id');
            Route::put('/{id}', 'update')->name('update')->whereNumber('id');
            Route::patch('/{id}', 'update')->name('update.patch')->whereNumber('id');
            Route::post('/{id}/messages', 'reply')->name('messages.store')->whereNumber('id');
            Route::patch('/{id}/status', 'transition')->name('status.update')->whereNumber('id');
            Route::patch('/{id}/assignment', 'assign')->name('assignment.update')->whereNumber('id');
            Route::post('/{id}/escalate', 'escalate')->name('escalate')->whereNumber('id');
            Route::get('/{id}/attachments/{attachmentId}', 'download')->name('attachments.download')->whereNumber(['id', 'attachmentId']);
            Route::get('/{id}/image', 'downloadImage')->name('image.download')->whereNumber('id');
            Route::post('/{id}/route-to/{tenantId}', 'routeLegacy')->name('routing.update')->whereNumber(['id', 'tenantId']);
        });

});
