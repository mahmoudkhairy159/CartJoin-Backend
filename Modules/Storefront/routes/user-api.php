<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Storefront\App\Http\Controllers\User\StockWatchController;
use Modules\Storefront\App\Http\Controllers\User\StorefrontController;
use Modules\Storefront\App\Http\Middleware\MaintenanceModeMiddleware;

/*
    |--------------------------------------------------------------------------
    | Public Storefront Routes (composition / BFF surface)
    |--------------------------------------------------------------------------
    |
    | Guest-accessible. The tenant is resolved inside the controller via the
    | StorefrontTenantResolver (auth claim -> host subdomain -> validated
    | X-Tenant-Id header). The MaintenanceModeMiddleware short-circuits to 503
    | before the controller when the resolved tenant is in maintenance mode.
    |
*/

Route::prefix('v1')->name('user-api.')->group(function () {
    // The maintenance page needs the published appearance while commerce is paused.
    Route::get('/storefront/design', [StorefrontController::class, 'publicDesign'])->name('storefront.design.public');

    Route::prefix('storefront')->name('storefront.')->middleware(MaintenanceModeMiddleware::class)->group(function () {
        Route::match(['get', 'put', 'delete'], '/stock-watches/{variant}', [StockWatchController::class, 'handle'])
            ->middleware('auth:user-api')->whereNumber('variant')->name('stock-watch');
        Route::get('/home', [StorefrontController::class, 'home'])->name('home');
        Route::get('/facets', [StorefrontController::class, 'facets'])->name('facets');
        Route::get('/products', [StorefrontController::class, 'products'])->name('products.index');
        Route::get('/products/{slug}', [StorefrontController::class, 'productDetail'])->name('products.show');
        Route::get('/settings', [StorefrontController::class, 'publicSettings'])->name('settings.public');
        Route::get('/purchase-availability', [StorefrontController::class, 'purchaseAvailability'])->name('purchase-availability');
    });
});
