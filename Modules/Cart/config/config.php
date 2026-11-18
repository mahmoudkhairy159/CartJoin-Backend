<?php

declare(strict_types=1);

return [
    'recovery_enabled' => env('CART_RECOVERY_ENABLED', false),
    'recovery_source_is_test' => env('CART_RECOVERY_SOURCE_IS_TEST', true),
    'name' => 'Cart',

    // Number of days an authenticated-user cart stays alive. Refreshed on
    // every mutation; expired carts are deleted by ExpireCartsJob.
    'expiry_days' => env('CART_EXPIRY_DAYS', 7),

    // Soft cap on the number of distinct variant lines per cart.
    'max_items' => env('CART_MAX_ITEMS', 50),

    // Default currency used when creating a cart for a tenant. A future
    // Tenant Settings feature will override this per-tenant.
    'default_currency' => env('CART_DEFAULT_CURRENCY', 'USD'),
];
