<?php

declare(strict_types=1);

/**
 * Vendor-portal ACL tree (vendor-api guard).
 *
 * Merged into the global `vendor-acl` config key by
 * CurrencyServiceProvider::registerConfig() — mirrors Modules/Brand and
 * Modules/Area's vendor_acl.php. The vendor surface is read-only
 * (index/show/list-dropdown — see routes/vendor-api.php), so only
 * `vendor.currencies.show` is exposed here. Namespaced `vendor.{resource}.
 * {action}` to match the platform's vendor-guard convention (Modules/Area,
 * Modules/Core, Modules/Product), not the bare `currencies.show` the admin/
 * tenant surfaces use.
 */
return [
    'currencies' => [
        'name' => 'currency::app.vendor.currencies.currencies',
        'sort' => 11,
        'permissions' => [
            [
                'key' => 'vendor.currencies.show',
                'name' => 'currency::app.vendor.currencies.show',
            ],
        ],
    ],
];
