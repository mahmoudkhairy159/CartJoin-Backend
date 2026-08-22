<?php

declare(strict_types=1);

/**
 * Platform-Admin ACL keys for the Inventory module.
 *
 * Shape note: this file previously used `'inventory' => ['balances' => [...]]`
 * — a nested array of bare key strings — instead of the `name` / `sort` /
 * `permissions` structure every other module uses. That made the group
 * unreadable to both the platform-admin dashboard, which threw on the missing
 * `name` and took the whole role editor down, and to the frontend
 * permission-key generator, which skipped it, so this key never reached the
 * typed `PermissionKey` union.
 */
return [
    'inventory' => [
        'name' => 'Inventory',
        // Appended after the highest sort currently in use (285) rather than
        // guessing a position inside the existing grouping.
        'sort' => 290,
        'permissions' => [
            [
                'key' => 'inventory.balances.show',
                'name' => 'Show inventory balances',
            ],
        ],
    ],
];
