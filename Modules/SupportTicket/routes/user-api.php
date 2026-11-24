<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\SupportTicket\App\Http\Controllers\User\SupportTicketController;

/*
    |--------------------------------------------------------------------------
    | User API Routes — SupportTicket Module
    |--------------------------------------------------------------------------
    |
    | Authenticated users can submit support tickets and view their own.
    |
*/

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function () {

    Route::controller(SupportTicketController::class)
        ->prefix('support-tickets')
        ->name('support-tickets.')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:10,1,support-ticket-create')->name('store');
            Route::get('/{id}', 'show')->name('show')->whereNumber('id');
            Route::put('/{id}/read', 'markRead')->name('read')->whereNumber('id');
            Route::post('/{id}/messages', 'reply')->middleware('throttle:30,1,support-ticket-reply')->name('messages.store')->whereNumber('id');
            Route::patch('/{id}/status', 'transition')->name('status.update')->whereNumber('id');
            Route::post('/{id}/follow-ups', 'followUp')->middleware('throttle:10,1,support-ticket-create')->name('follow-ups.store')->whereNumber('id');
            Route::get('/{id}/attachments/{attachmentId}', 'download')->name('attachments.download')->whereNumber(['id', 'attachmentId']);
            Route::get('/{id}/image', 'downloadImage')->name('image.download')->whereNumber('id');
        });

});
