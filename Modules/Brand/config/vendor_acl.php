<?php

declare(strict_types=1);

/**
 * Vendor-portal ACL tree (vendor-api guard).
 *
 * Merged into the global `vendor-acl` config key by BrandServiceProvider.
 * The vendor surface is read-only (index/show only — see routes/vendor-api.php),
 * so only the `brands.show` permission is exposed here.
 */
return [
    'brands' => [
        'name' => 'brand::app.brands.brands',
        'sort' => 30,
        'permissions' => [
            [
                'key' => 'brands.show',
                'name' => 'brand::app.brands.show',
            ],
        ],
    ],
];
