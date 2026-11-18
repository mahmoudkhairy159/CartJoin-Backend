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
            Route::put('/{id}', 'update')->name('update')->whereNumber('id');
            Route::patch('/{id}', 'update')->whereNumber('id');
        });

});
