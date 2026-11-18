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
            Route::put('/{id}', 'update')->name('update')->whereNumber('id');
            Route::patch('/{id}', 'update')->whereNumber('id');
        });

});
