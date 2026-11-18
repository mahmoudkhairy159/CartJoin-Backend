<?php

declare(strict_types=1);

return [
    'wishlist' => [
        'tenant-missing' => 'Tenant context is required. Provide a valid X-Tenant-Id header.',
        'items' => [
            'added' => 'Item added to wishlist.',
            'removed' => 'Item removed from wishlist.',
            'moved-to-cart' => 'Item moved to cart.',
            'limit-reached' => 'Wishlist item limit reached.',
            'not-found' => 'Item not found in wishlist.',
            'unavailable' => 'This item is no longer available.',
            'already-saved' => 'Item is already in your wishlist.',
            'cart-unavailable' => 'Cart is not available right now.',
        ],
    ],
];
