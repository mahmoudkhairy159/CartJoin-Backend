<?php

declare(strict_types=1);

/**
 * Platform-Admin ACL keys for the Storefront module (Constitution Principle IV).
 *
 * Merged into the platform-wide `acl` catalog by StorefrontServiceProvider.
 * Platform Admin has read-only oversight of any tenant's storefront settings.
 */
return [
    'storefront' => [
        'storefront.settings.show' => [
            'name' => 'Show storefront settings',
            'description' => 'View any tenant\'s storefront settings (cross-tenant oversight).',
        ],
    ],
];
