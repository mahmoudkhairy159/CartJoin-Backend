<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\ShippingProvider\App\Http\Controllers\Admin\BostaStatementExceptionController;
use Modules\ShippingProvider\App\Http\Controllers\Admin\ShippingProviderController;

Route::prefix('v1')->name('admin-api.')->middleware('auth:admin-api')->group(function () {

    Route::get('/shipping-providers/bosta/statement-exceptions', [BostaStatementExceptionController::class, 'index'])
        ->middleware('permission:shipping-providers.show-cod-statements')
        ->name('shipping-providers.bosta.statement-exceptions.index');

    Route::controller(ShippingProviderController::class)
        ->name('shipping-providers.')
        ->prefix('/shipping-providers')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->name('show')->whereNumber('id');
            Route::put('/{id}', 'update')->name('update')->whereNumber('id');
            Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id');
        });

});
