<?php

declare(strict_types=1);

/**
 * Tenant-Admin ACL keys for the Storefront module (Constitution Principle IV).
 *
 * Merged into the platform-wide `tenant_acl` catalog by StorefrontServiceProvider.
 * A Tenant Admin manages their OWN storefront settings, home layout, and
 * maintenance mode (never another tenant's).
 */
return [
    'storefront' => [
        'discovery.manage' => ['name' => 'Manage global discovery publication', 'description' => 'Opt in the store and selected offers for independent platform review.'],
        'storefront.settings.manage' => [
            'name' => 'Manage storefront settings',
            'description' => 'Configure storefront settings, branding, and maintenance mode for the acting tenant.',
        ],
        'storefront.home.manage' => [
            'name' => 'Manage home page layout',
            'description' => 'Configure the storefront home-page layout (home_config).',
        ],
    ],
];
