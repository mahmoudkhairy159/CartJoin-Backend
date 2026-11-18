<?php

declare(strict_types=1);

return [
    'roles' => [
        'name' => 'tenantadmin::app.tenant.roles.roles',
        'sort' => 11,
        'permissions' => [
            [
                'key' => 'roles.show',
                'name' => 'tenantadmin::app.tenant.roles.show',
            ],
            [
                'key' => 'tenant-roles.show',
                'name' => 'tenantadmin::app.tenant.tenant-roles.show',
            ],
            // GAP-001: Tenant Owner/Admin can create and manage their own
            // tenant-scoped roles — previously only Platform Admin held these.
            [
                'key' => 'tenant-roles.create',
                'name' => 'tenantadmin::app.tenant.tenant-roles.create',
            ],
            [
                'key' => 'tenant-roles.update',
                'name' => 'tenantadmin::app.tenant.tenant-roles.update',
            ],
            [
                'key' => 'tenant-roles.destroy',
                'name' => 'tenantadmin::app.tenant.tenant-roles.destroy',
            ],
        ],
    ],

    'tenant-admins' => [
        'name' => 'tenantadmin::app.tenant.tenant_admins.tenant_admins',
        'sort' => 12,
        'permissions' => [
            [
                'key' => 'tenant-admins.show',
                'name' => 'tenantadmin::app.tenant.tenant_admins.show',
            ],
            [
                'key' => 'tenant-admins.create',
                'name' => 'tenantadmin::app.tenant.tenant_admins.create',
            ],
            [
                'key' => 'tenant-admins.update',
                'name' => 'tenantadmin::app.tenant.tenant_admins.update',
            ],
            [
                'key' => 'tenant-admins.destroy',
                'name' => 'tenantadmin::app.tenant.tenant_admins.destroy',
            ],
            [
                'key' => 'tenant-admins.export',
                'name' => 'tenantadmin::app.tenant.tenant_admins.export',
            ],
            [
                'key' => 'tenant-admins.import',
                'name' => 'tenantadmin::app.tenant.tenant_admins.import',
            ],
        ],
    ],

];
