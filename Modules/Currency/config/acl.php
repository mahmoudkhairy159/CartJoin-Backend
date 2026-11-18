<?php

declare(strict_types=1);

/**
 * Platform-admin ACL tree for the Currency module.
 *
 * Merged into the global `acl` config key by CurrencyServiceProvider and
 * consumed by core()->getACL() / the admin role editor.
 *
 * Currency is foundational reference data (P0), so it sorts near the top of
 * the permission tree.
 */
return [
    'currencies' => [
        'name' => 'currency::app.admin.currencies.currencies',
        'sort' => 10,
        'permissions' => [
            [
                'key' => 'currencies.show',
                'name' => 'currency::app.admin.currencies.show',
            ],
            [
                'key' => 'currencies.create',
                'name' => 'currency::app.admin.currencies.create',
            ],
            [
                'key' => 'currencies.update',
                'name' => 'currency::app.admin.currencies.update',
            ],
            [
                'key' => 'currencies.destroy',
                'name' => 'currency::app.admin.currencies.destroy',
            ],
        ],
    ],
];
