<?php

declare(strict_types=1);

return [
    'cart' => [
        'retrieved' => 'Cart retrieved.',
        'tenant-missing' => 'Tenant context is required.',
        'coupon-unavailable' => 'Coupon service is not available right now.',
        'shipping-unavailable' => 'Shipping service is not available right now.',
        'shipping-estimates' => 'Shipping estimates retrieved.',
        'expired' => 'Your cart expired and was emptied. Add your items again.',
        'estimates-empty' => 'No shipping methods available for this destination.',
    ],
    'cart-item' => [
        'added' => 'Item added to cart.',
        'updated' => 'Cart item updated.',
        'removed' => 'Item removed from cart.',
        'not-found' => 'Cart item not found.',
        'variant-not-found' => 'Selected variant does not exist.',
        'variant-inactive' => 'Selected variant is not available.',
        'quantity-adjusted' => 'Requested quantity exceeded available stock and was adjusted.',
        'inventory-unchecked' => 'We couldn’t check stock, so we kept the quantity you requested.',
        'limit-reached' => 'Cart has reached the maximum number of distinct items.',
    ],
];
