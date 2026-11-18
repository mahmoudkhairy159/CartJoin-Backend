<?php

declare(strict_types=1);

use Modules\Banner\App\Enums\BannerPlacement;

return [
    'name' => 'Banner',

    /**
     * Cache TTL (minutes) for active-banner reads per tenant+placement.
     * Matches banner.md spec.
     */
    'cache_ttl_minutes' => 10,

    /**
     * Placement registry — the source of truth for valid placement keys.
     * Mirrors BannerPlacement enum cases; configurable description text.
     */
    'placements' => [
        BannerPlacement::HOMEPAGE_HERO->key() => [
            'value' => BannerPlacement::HOMEPAGE_HERO->value,
            'description' => 'Main hero carousel',
        ],
        BannerPlacement::HOMEPAGE_PROMO->key() => [
            'value' => BannerPlacement::HOMEPAGE_PROMO->value,
            'description' => 'Secondary promotional section',
        ],
        BannerPlacement::CATEGORY_TOP->key() => [
            'value' => BannerPlacement::CATEGORY_TOP->value,
            'description' => 'Above category product listing',
        ],
        BannerPlacement::PRODUCT_PAGE_SIDE->key() => [
            'value' => BannerPlacement::PRODUCT_PAGE_SIDE->value,
            'description' => 'Product detail sidebar',
        ],
        BannerPlacement::POPUP->key() => [
            'value' => BannerPlacement::POPUP->value,
            'description' => 'Modal overlay',
        ],
        BannerPlacement::SIDEBAR_STICKY->key() => [
            'value' => BannerPlacement::SIDEBAR_STICKY->value,
            'description' => 'Persistent sidebar banner',
        ],
    ],
];
