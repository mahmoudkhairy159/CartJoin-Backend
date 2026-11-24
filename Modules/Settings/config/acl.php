<?php

declare(strict_types=1);

/**
 * Admin ACL tree (admin-api guard) for the Settings module.
 *
 * Merged into the global `acl` config key by SettingsServiceProvider. Every
 * key here is gated by a `permission:<key>` middleware entry on an Admin
 * controller action — Constitution Principle IV (guard AND permission), shipped
 * from day one rather than retrofitted.
 */
return [

    'platform-settings' => [
        'name' => 'settings::app.acl.platform-settings.platform-settings',
        'sort' => 80,
        'permissions' => [
            [
                'key' => 'settings.platform.show',
                'name' => 'settings::app.acl.platform-settings.show',
            ],
            [
                'key' => 'settings.platform.manage',
                'name' => 'settings::app.acl.platform-settings.manage',
            ],
        ],
    ],

    'tenant-settings' => [
        'name' => 'settings::app.acl.tenant-settings.tenant-settings',
        'sort' => 81,
        'permissions' => [
            [
                'key' => 'settings.tenant.show',
                'name' => 'settings::app.acl.tenant-settings.show',
            ],
            [
                'key' => 'settings.tenant.manage',
                'name' => 'settings::app.acl.tenant-settings.manage',
            ],
            [
                'key' => 'settings.tenant.export',
                'name' => 'settings::app.acl.tenant-settings.export',
            ],
            [
                'key' => 'settings.tenant.import',
                'name' => 'settings::app.acl.tenant-settings.import',
            ],
        ],
    ],

    'feature-flags' => [
        'name' => 'settings::app.acl.feature-flags.feature-flags',
        'sort' => 82,
        'permissions' => [
            [
                'key' => 'settings.feature-flags.show',
                'name' => 'settings::app.acl.feature-flags.show',
            ],
            [
                'key' => 'settings.feature-flags.manage',
                'name' => 'settings::app.acl.feature-flags.manage',
            ],
        ],
    ],

    'feature-releases' => [
        'name' => 'settings::feature_releases.acl.group',
        'sort' => 83,
        'permissions' => [
            ['key' => 'settings.feature-releases.show', 'name' => 'settings::feature_releases.acl.show'],
            ['key' => 'settings.feature-releases.manage', 'name' => 'settings::feature_releases.acl.manage'],
            ['key' => 'settings.feature-releases.approve', 'name' => 'settings::feature_releases.acl.approve'],
            ['key' => 'settings.feature-releases.emergency', 'name' => 'settings::feature_releases.acl.emergency'],
        ],
    ],

    'feature-release-notices' => [
        'name' => 'settings::release_operations.communicate',
        'sort' => 84,
        'permissions' => [
            [
                'key' => 'settings.feature-releases.communicate',
                'name' => 'settings::release_operations.communicate',
            ],
        ],
    ],
];
