<?php

use Illuminate\Support\Facades\Route;
use Modules\ContactMessage\App\Http\Controllers\Tenant\ContactMessageController;

/*
    |--------------------------------------------------------------------------
    | Tenant API Routes — ContactMessage Module
    |--------------------------------------------------------------------------
    |
    | Tenant-scoped contact message management. Every query is forced-scoped
    | to the authenticated tenant's tenant_id (Constitution Principle I).
    |
*/

Route::prefix('v1')->name('tenant-api.')->group(function () {

    Route::controller(ContactMessageController::class)
        ->prefix('contact-messages')
        ->name('contact-messages.')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{id}', 'show')->name('show')->whereNumber('id');
            Route::patch('/{id}/update-status', 'updateStatus')->name('update-status')->whereNumber('id');
            Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id');
        });

});
