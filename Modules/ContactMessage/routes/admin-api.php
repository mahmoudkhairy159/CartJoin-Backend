<?php

use Illuminate\Support\Facades\Route;
use Modules\ContactMessage\App\Http\Controllers\Admin\ContactMessageController;
use Modules\ContactMessage\App\Http\Controllers\Admin\Reports\ContactMessageReportController;

/*
    |--------------------------------------------------------------------------
    | Admin API Routes — ContactMessage Module
    |--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('admin-api.')->group(function () {

    // Contact messages management
    Route::controller(ContactMessageController::class)
        ->prefix('contact-messages')
        ->name('contact-messages.')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{id}', 'show')->name('show')->whereNumber('id');
            Route::patch('/{id}/update-status', 'updateStatus')->name('update-status')->whereNumber('id');
            Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id');
        });

    // Contact messages reports
    Route::controller(ContactMessageReportController::class)
        ->prefix('reports/contact-messages')
        ->name('reports.contact-messages.')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/export', 'export')->name('export')->middleware('throttle:5,1');
        });

});
