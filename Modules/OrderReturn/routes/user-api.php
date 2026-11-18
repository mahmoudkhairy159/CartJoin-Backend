<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\OrderReturn\App\Http\Controllers\User\OrderReturnController;

/*
|--------------------------------------------------------------------------
| User API Routes — OrderReturn Module
|--------------------------------------------------------------------------
|
| Customers check eligibility, preview the refund, open a return, and attach
| reverse-logistics tracking for their own orders. tenant_id and user_id come
| from the JWT claim; order ownership is re-checked through
| OrderServiceInterface::findOneForUser().
|
*/

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function () {
    Route::get('orders/{order}/return-eligibility', [OrderReturnController::class, 'eligibility'])
        ->whereNumber('order')
        ->name('returns.eligibility');

    Route::post('orders/{order}/returns/preview', [OrderReturnController::class, 'preview'])
        ->whereNumber('order')
        ->name('returns.preview');

    Route::post('orders/{order}/returns', [OrderReturnController::class, 'store'])
        ->whereNumber('order')
        ->name('returns.store');

    Route::get('returns', [OrderReturnController::class, 'index'])
        ->name('returns.index');

    Route::get('returns/{return}', [OrderReturnController::class, 'show'])
        ->whereNumber('return')
        ->name('returns.show');

    Route::post('returns/{return}/shipment', [OrderReturnController::class, 'attachShipment'])
        ->whereNumber('return')
        ->name('returns.shipment');
});
