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
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->name('show')->whereNumber('id');
        });

});
