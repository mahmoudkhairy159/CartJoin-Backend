<?php

use Illuminate\Support\Facades\Route;
use Modules\Cart\App\Http\Controllers\User\CartController;

/*
    |--------------------------------------------------------------------------
    | User API Routes — Cart
    |--------------------------------------------------------------------------
    |
    | Buyer-facing cart surface under api/user/v1, guarded by the user-api
    | JWT guard. Tenant is resolved from the X-Tenant-Id header inside the
    | controller; tenant_id never appears in the request body.
    |
*/

Route::prefix('v1')->name('user-api.')->middleware('auth:user-api')->group(function () {
    // Cart root — view + (coupon / shipping helpers)
    Route::get('cart', [CartController::class, 'index'])->name('cart.index');
    Route::post('cart/coupon', [CartController::class, 'applyCoupon'])->name('cart.coupon.apply');
    Route::delete('cart/coupon', [CartController::class, 'removeCoupon'])->name('cart.coupon.remove');
    Route::post('cart/shipping-estimate', [CartController::class, 'shippingEstimate'])->name('cart.shipping-estimate');
    Route::post('cart/gift-cards', [CartController::class, 'applyGiftCard'])->name('cart.gift-cards.store');
    Route::delete('cart/gift-cards/{applicationId}', [CartController::class, 'removeGiftCard'])->name('cart.gift-cards.destroy')->whereNumber('applicationId');

    // Loyalty redemption — preview is read-only; apply/remove manage the
    // active cart reservation via the LoyaltyCheckoutInterface.
    Route::post('cart/loyalty-redemption/preview', [CartController::class, 'previewLoyalty'])->name('cart.loyalty.preview')->middleware('throttle:loyalty-preview');
    Route::put('cart/loyalty-redemption', [CartController::class, 'applyLoyalty'])->name('cart.loyalty.apply')->middleware('throttle:loyalty-apply');
    Route::delete('cart/loyalty-redemption', [CartController::class, 'removeLoyalty'])->name('cart.loyalty.destroy');

    // Cart items
    Route::post('cart/items', [CartController::class, 'store'])->name('cart.items.store');
    Route::put('cart/items/{itemId}', [CartController::class, 'update'])->name('cart.items.update');
    Route::delete('cart/items/{itemId}', [CartController::class, 'destroy'])->name('cart.items.destroy');
});
