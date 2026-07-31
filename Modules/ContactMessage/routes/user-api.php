<?php

use Illuminate\Support\Facades\Route;
use Modules\ContactMessage\App\Http\Controllers\User\ContactMessageController;

/*
    |--------------------------------------------------------------------------
    | User API Routes — ContactMessage Module
    |--------------------------------------------------------------------------
    |
    | Authenticated users can submit contact messages and view their own.
    |
*/

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function () {

    Route::controller(ContactMessageController::class)
        ->prefix('contact-messages')
        ->name('contact-messages.')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store')->middleware('throttle:10,1');
            Route::get('/{id}', 'show')->name('show')->whereNumber('id');
        });

});
