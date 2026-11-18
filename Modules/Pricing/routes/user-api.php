<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Pricing\App\Http\Controllers\User\PriceQuoteController;

/*
    |--------------------------------------------------------------------------
    | User API Routes — Pricing Module (quote preview)
    |--------------------------------------------------------------------------
    | Public, tenant-scoped display/cart quote preview. Tenant resolved via
    | auth guard or X-Tenant-ID header for guests. Only quantity and
    | coupon_code are trusted client inputs.
*/

Route::prefix('v1')->name('user-api.')->group(function () {

    Route::get('products/{variant}/price-quote', [PriceQuoteController::class, 'show'])
        ->name('pricing.price-quote.show');

});
