<?php

declare(strict_types=1);

return [
    'tenants' => [
        'name' => 'tenant::app.admin.tenants.tenants',
        'sort' => 50,
        'permissions' => [
            [
                'key' => 'tenants.show',
                'name' => 'tenant::app.admin.tenants.show',
            ],
            [
                'key' => 'tenants.create',
                'name' => 'tenant::app.admin.tenants.create',
            ],
            [
                'key' => 'tenants.update',
                'name' => 'tenant::app.admin.tenants.update',
            ],
            [
                'key' => 'tenants.destroy',
                'name' => 'tenant::app.admin.tenants.destroy',
            ],
            [
                'key' => 'tenants.export',
                'name' => 'tenant::app.admin.tenants.export',
            ],
            [
                'key' => 'tenants.import',
                'name' => 'tenant::app.admin.tenants.import',
            ],
            [
                'key' => 'tenants.act-as',
                'name' => 'tenant::app.admin.tenants.act-as',
            ],
            ['key' => 'tenants.support-access', 'name' => 'tenant::branch.support-access'],
            [
                'key' => 'tenants.cross-tenant',
                'name' => 'tenant::app.admin.tenants.cross-tenant',
            ],
        ],
    ],

    // REQ-027-006: branch management gets its own permission group so it can be
    // granted independently of tenant management (previously reused tenants.*).
    // Custom roles that previously relied on tenants.* for branch actions must
    // be granted these new keys — see specs/027-tenant-audit. Roles with
    // permission_type=all are unaffected (they bypass the catalog).
    'tenant-branches' => [
        'name' => 'tenant::app.admin.tenant_branches.tenant_branches',
        'sort' => 51,
        'permissions' => [
            [
                'key' => 'tenant-branches.show',
                'name' => 'tenant::app.admin.tenant_branches.show',
            ],
            [
                'key' => 'tenant-branches.create',
                'name' => 'tenant::app.admin.tenant_branches.create',
            ],
            [
                'key' => 'tenant-branches.update',
                'name' => 'tenant::app.admin.tenant_branches.update',
            ],
            [
                'key' => 'tenant-branches.destroy',
                'name' => 'tenant::app.admin.tenant_branches.destroy',
            ],
            [
                'key' => 'tenant-branches.export',
                'name' => 'tenant::app.admin.tenant_branches.export',
            ],
            [
                'key' => 'tenant-branches.import',
                'name' => 'tenant::app.admin.tenant_branches.import',
            ],
        ],
    ],

];
