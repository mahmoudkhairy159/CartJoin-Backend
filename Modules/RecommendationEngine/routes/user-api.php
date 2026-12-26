<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\RecommendationEngine\App\Http\Controllers\User\RecommendationEngineController;
use Modules\Storefront\App\Http\Middleware\MaintenanceModeMiddleware;

/*
    |--------------------------------------------------------------------------
    | User / Public API Routes — RecommendationEngine
    |--------------------------------------------------------------------------
    |
    | Browse rails (related, frequently-bought-together, trending,
    | recently-viewed, track-view, track) are PUBLIC per the doc's Actors
    | table ("Guest / User | public"). Only `personalized` requires
    | authentication — it is isolated in its own auth-gated group below.
    |
*/

Route::prefix('v1')->name('user-api.')->middleware(MaintenanceModeMiddleware::class)->group(function () {

    // ---- Public browse + telemetry (no auth) ----
    Route::controller(RecommendationEngineController::class)->group(function () {
        Route::get('products/{id}/related', 'related')->whereNumber('id')->name('products.related');
        Route::get('products/{id}/frequently-bought-together', 'frequentlyBoughtTogether')->whereNumber('id')->name('products.fbt');
        Route::get('recommendations/trending', 'trending')->name('recommendations.trending');
        Route::get('recommendations/recently-viewed', 'recentlyViewed')->name('recommendations.recently-viewed');

        // Telemetry beacons — queued, never sync (REQ-070-010).
        Route::post('products/{id}/track-view', 'trackView')->whereNumber('id')->middleware('throttle:120,1')->name('products.track-view');
        Route::post('recommendations/{productId}/track', 'track')->whereNumber('productId')->middleware('throttle:120,1')->name('recommendations.track');
    });

    // ---- Authenticated only ----
    Route::middleware('auth:user-api')->controller(RecommendationEngineController::class)->group(function () {
        Route::get('recommendations/personalized', 'personalized')->name('recommendations.personalized');
    });
});
