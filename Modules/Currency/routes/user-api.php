<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Currency\App\Http\Controllers\User\CurrencyController;

/*
    |--------------------------------------------------------------------------
    | User API Routes
    |--------------------------------------------------------------------------
    |
    | Storefront-facing read-only access to active currencies.
    |
*/

Route::prefix('v1')->name('user-api.')->group(function () {

    Route::controller(CurrencyController::class)->name('currencies.')->prefix('/currencies')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

});
