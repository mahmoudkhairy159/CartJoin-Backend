<?php

declare(strict_types=1);

/**
 * Platform-Admin ACL keys for the Storefront module (Constitution Principle IV).
 *
 * Merged into the platform-wide `acl` catalog by StorefrontServiceProvider.
 * Platform Admin has read-only oversight of any tenant's storefront settings.
 *
 * Shape note: this file previously nested permission keys directly under the
 * group (`'storefront' => ['storefront.settings.show' => [...]]`) instead of
 * the `name` / `sort` / `permissions` structure every other module uses. That
 * made the group unreadable to both the platform-admin dashboard — which threw
 * on the missing `name` and took the whole role editor down — and to the
 * frontend permission-key generator, which skipped it, so this key never
 * reached the typed `PermissionKey` union.
 */
return [
    'storefront' => [
        'name' => 'Storefront',
        // Appended after the highest sort currently in use (285) rather than
        // guessing a position inside the existing grouping.
        'sort' => 300,
        'permissions' => [
            ['key' => 'discovery.review', 'name' => 'Review global discovery publication'],
            [
                'key' => 'storefront.settings.show',
                'name' => 'Show storefront settings',
            ],
        ],
    ],
];
