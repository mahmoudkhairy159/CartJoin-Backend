<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Storefront\App\Http\Controllers\ShoppingMeasurementController;
use Modules\Storefront\App\Http\Controllers\User\StockWatchController;
use Modules\Storefront\App\Http\Controllers\User\StorefrontController;
use Modules\Storefront\App\Http\Controllers\User\StorefrontDesignAssetController;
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
    Route::get('storefront/design/assets/{tenant}/{asset}/{file}', [StorefrontDesignAssetController::class, 'show'])
        ->whereNumber('tenant')->name('storefront.design.assets.show');
    Route::prefix('storefront/measurement')->name('storefront.measurement.')->group(function (): void {
        $controller = ShoppingMeasurementController::class;
        Route::get('policy', [$controller, 'policy'])->name('policy');
        Route::post('journeys', [$controller, 'admit'])->middleware('throttle:10,1')->name('admit');
        Route::get('journeys/current', [$controller, 'current'])->name('current');
        Route::delete('journeys/current', [$controller, 'withdraw'])->middleware('throttle:30,1')->name('withdraw');
        Route::post('search-clicks', [$controller, 'searchClick'])->middleware([MaintenanceModeMiddleware::class, 'throttle:90,1'])->name('search-click');
        Route::post('product-views/{product}', [$controller, 'productView'])->whereNumber('product')->middleware([MaintenanceModeMiddleware::class, 'throttle:120,1'])->name('product-view');
        Route::post('banner-events/{banner}', [$controller, 'bannerEvent'])->whereNumber('banner')->middleware([MaintenanceModeMiddleware::class, 'throttle:120,1'])->name('banner-event');
    });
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
