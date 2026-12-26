<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Cart\App\Http\Controllers\User\CartController;
use Modules\Cart\App\Http\Controllers\User\GuestCartController;
use Modules\Cart\App\Http\Controllers\User\GuestClaimController;
use Modules\Cart\App\Http\Controllers\User\GuestSessionController;
use Modules\Cart\App\Http\Controllers\User\GuestTrackingController;
use Modules\Cart\App\Http\Middleware\AuthenticateGuestShopping;
use Modules\Invoice\App\Http\Controllers\User\CheckoutSessionController;
use Modules\Invoice\App\Http\Controllers\User\GuestCheckoutController;
use Modules\Invoice\App\Http\Controllers\User\GuestInvoiceController;
use Modules\Payment\App\Http\Controllers\User\PaymentController;

// A guest capability authenticates only this allowlist; account routes retain JWT auth.
Route::prefix('v1/guest')->name('guest-api.')->group(function (): void {
    Route::post('tracking/request', [GuestTrackingController::class, 'requestCode'])->middleware('throttle:5,1,guest-tracking.request')->name('tracking.request');
    Route::post('tracking', [GuestTrackingController::class, 'show'])->middleware('throttle:5,1,guest-tracking.show')->name('tracking.show');
    Route::post('session', [GuestSessionController::class, 'store'])->middleware('throttle:10,1,guest-session.store')->name('session.store');
    Route::middleware([AuthenticateGuestShopping::class, 'throttle:60,1,guest-shopping'])->group(function (): void {
        $cart = GuestCartController::class;
        Route::get('cart', [$cart, 'index'])->name('cart.index');
        Route::post('cart/items', [$cart, 'store'])->name('cart.items.store');
        Route::put('cart/items/{itemId}', [$cart, 'update'])->whereNumber('itemId')->name('cart.items.update');
        Route::delete('cart/items/{itemId}', [$cart, 'destroy'])->whereNumber('itemId')->name('cart.items.destroy');
        Route::post('cart/shipping-estimate', [$cart, 'shippingEstimate'])->name('cart.shipping-estimate');
        Route::post('checkout/start', [CheckoutSessionController::class, 'start'])->middleware('throttle:30,1,guest-checkout.start')->name('checkout.start');
        Route::get('checkout/recover', [CheckoutSessionController::class, 'recover'])->name('checkout.recover');
        Route::get('checkout/{checkout}', [CheckoutSessionController::class, 'recover'])->whereUuid('checkout')->name('checkout.status');
        Route::post('checkout/{checkout}/buy-again', [CheckoutSessionController::class, 'start'])->whereUuid('checkout')->middleware('throttle:10,1,guest-checkout.buy-again')->name('checkout.buy-again');
        Route::post('checkout', [GuestCheckoutController::class, 'checkout'])->middleware('throttle:10,1,guest-checkout')->name('checkout');
        $invoices = GuestInvoiceController::class;
        Route::get('invoices/{invoice}', [$invoices, 'show'])->whereNumber('invoice')->name('invoices.show');
        Route::get('invoices/{invoice}/pdf', [$invoices, 'pdf'])->whereNumber('invoice')->name('invoices.pdf');
        Route::get('payment/methods', [PaymentController::class, 'methods'])->name('payment.methods');
        // BE-3 (3 + 4b): guest equivalents of the buyer polling and
        // resume-payment endpoints, guarded by the same guest capability
        // middleware and throttled like the authenticated user routes.
        Route::get('invoices/{invoice}/payment-status', [PaymentController::class, 'paymentStatus'])
            ->whereNumber('invoice')->middleware('throttle:30,1,guest-payment.invoice-status')->name('payment.invoice-status');
        Route::post('invoices/{invoice}/resume-payment', [PaymentController::class, 'resumeInvoice'])
            ->whereNumber('invoice')->middleware('throttle:15,1,guest-payment.resume-invoice')->name('payment.resume-invoice');
        Route::post('claim/request', [GuestClaimController::class, 'requestCode'])->middleware('throttle:5,1,guest-claim')->name('claim.request');
        Route::post('claim', [GuestClaimController::class, 'claim'])->middleware('throttle:5,1,guest-claim')->name('claim');
    });
});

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
    Route::put('cart/from-orders/{orderId}', [CartController::class, 'repeatOrder'])->whereNumber('orderId')->name('cart.repeat-order');
    Route::post('cart/merge-guest', [GuestSessionController::class, 'merge'])->middleware('throttle:10,1')->name('cart.merge-guest');
    // Cart root — view + (coupon / shipping helpers)
    Route::get('cart', [CartController::class, 'index'])->name('cart.index');
    Route::post('cart/coupon', [CartController::class, 'applyCoupon'])->middleware('throttle:20,1')->name('cart.coupon.apply');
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
    Route::put('cart/items/{itemId}', [CartController::class, 'update'])->whereNumber('itemId')->name('cart.items.update');
    Route::delete('cart/items/{itemId}', [CartController::class, 'destroy'])->whereNumber('itemId')->name('cart.items.destroy');
});
