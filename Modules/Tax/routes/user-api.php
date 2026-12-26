<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Tax\App\Http\Controllers\User\TaxController;

/*
    |--------------------------------------------------------------------------
    | User API Routes — Tax Module (read-only)
    |--------------------------------------------------------------------------
*/

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function () {

    Route::controller(TaxController::class)->prefix('taxes')->name('taxes.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

});
