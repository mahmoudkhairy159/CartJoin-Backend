<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Wishlist\App\Http\Controllers\User\WishlistController;

/*
    |--------------------------------------------------------------------------
    | User API Routes — Wishlist
    |--------------------------------------------------------------------------
    | Buyer-surface wishlist endpoints. Tenant context is resolved from the
    | X-Tenant-Id header inside the controller, never from the body.
    |
*/

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function () {

    Route::controller(WishlistController::class)->name('wishlist.')->prefix('/wishlist')->group(function () {
        Route::get('/', 'index')->name('index');

        Route::post('/items', 'store')->name('items.store');
        Route::delete('/items/{variantId}', 'destroy')->whereNumber('variantId')->name('items.destroy');
        Route::post('/items/{variantId}/move-to-cart', 'moveToCart')->whereNumber('variantId')->name('items.move-to-cart');
    });

});
