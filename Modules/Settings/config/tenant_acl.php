<?php

declare(strict_types=1);

/**
 * Tenant ACL tree (tenant-api guard) for the Settings module.
 *
 * Merged into the global `tenant_acl` config key by SettingsServiceProvider.
 * A Tenant Admin acts only on their OWN tenant's row — the tenant_id is
 * resolved from guard context, never the body — so there is no per-tenant
 * dimension in the permission keys themselves.
 */
return [

    'settings' => [
        'name' => 'settings::app.tenant-acl.settings.settings',
        'sort' => 80,
        'permissions' => [
            [
                'key' => 'settings.show',
                'name' => 'settings::app.tenant-acl.settings.show',
            ],
            [
                'key' => 'settings.manage',
                'name' => 'settings::app.tenant-acl.settings.manage',
            ],
            // Export only. There is deliberately no `settings.import` key on
            // this surface — an import writes keys a tenant admin cannot set
            // individually, so it stays a platform-admin operation.
            [
                'key' => 'settings.export',
                'name' => 'settings::app.tenant-acl.settings.export',
            ],
            [
                'key' => 'feature-policies.manage',
                'name' => 'settings::feature_policies.manage',
            ],
        ],
    ],

];
