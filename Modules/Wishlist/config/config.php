<?php

declare(strict_types=1);

return [
    'name' => 'Wishlist',

    // Maximum number of distinct variants a single wishlist may hold.
    'max_items' => env('WISHLIST_MAX_ITEMS', 200),
];
