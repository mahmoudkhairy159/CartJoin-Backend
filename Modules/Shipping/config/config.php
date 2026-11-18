<?php

declare(strict_types=1);

return [
    'name' => 'Shipping',
    // Kept off during integration of payment servicing, durable recipients and dashboard controls.
    'auto_fulfillment_enabled' => env('SHIPPING_AUTO_FULFILLMENT_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Zone resolution
    |--------------------------------------------------------------------------
    | Order in which area levels are probed when resolving a zone for a
    | destination address. First matching active zone wins.
    */
    'resolution_order' => ['city', 'state', 'country'],

    /*
    |--------------------------------------------------------------------------
    | Default weight unit
    |--------------------------------------------------------------------------
    | Used by the calculator when interpreting weight_based rate bands.
    | Forward-compatible: cart items/variants do not yet carry weight, so
    | the calculator falls back to 0 when missing.
    */
    'weight_unit' => env('SHIPPING_WEIGHT_UNIT', 'kg'),

    /*
    |--------------------------------------------------------------------------
    | Cart estimator (ShippingEstimatorInterface binding)
    |--------------------------------------------------------------------------
    | When true, the Shipping module binds Modules\Cart\App\Contracts\
    | ShippingEstimatorInterface to ShippingCalculatorService so cart-time
    | shipping estimates work end-to-end. Disable to fall back to Cart's
    | "shipping-unavailable" behavior (useful for tests).
    */
    'bind_cart_estimator' => (bool) env('SHIPPING_BIND_CART_ESTIMATOR', true),
];
