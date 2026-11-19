<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Pricing\App\Http\Controllers\User\PriceQuoteController;

/*
    |--------------------------------------------------------------------------
    | User API Routes — Pricing Module (quote preview)
    |--------------------------------------------------------------------------
    | Public, tenant-scoped display/cart quote preview. Tenant resolved via
    | the existing storefront tenant middleware. The buyer is resolved from
    | the user-api guard.
*/

Route::prefix('v1')->name('user-api.')->group(function () {

    Route::get('products/{variant}/price-quote', [PriceQuoteController::class, 'show'])
        ->whereNumber('variant')
        ->name('pricing.price-quote.show');
    Route::post('price-quotes/display', [PriceQuoteController::class, 'display'])
        ->name('pricing.price-quote.display');

});
