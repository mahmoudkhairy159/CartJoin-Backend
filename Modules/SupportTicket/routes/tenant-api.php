<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\SupportTicket\App\Http\Controllers\Tenant\SupportTicketController;

/*
    |--------------------------------------------------------------------------
    | Tenant API Routes — SupportTicket Module
    |--------------------------------------------------------------------------
    |
    | Tenant-scoped support ticket management. Every query is forced-scoped
    | to the authenticated tenant's tenant_id (Constitution Principle I).
    |
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {

    Route::controller(SupportTicketController::class)
        ->prefix('support-tickets')
        ->name('support-tickets.')
        ->group(function () {
            Route::get('/', 'index')->name('index');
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
        });

});
