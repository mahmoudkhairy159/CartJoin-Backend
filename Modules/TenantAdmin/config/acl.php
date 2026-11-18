<?php

declare(strict_types=1);

return [
    'tenant-roles' => [
        'name' => 'tenantadmin::app.admin.tenant_roles.roles',
        'sort' => 51,
        'permissions' => [
            [
                'key' => 'tenant-roles.show',
                'name' => 'tenantadmin::app.admin.tenant_roles.show',
            ],
            [
                'key' => 'tenant-roles.create',
                'name' => 'tenantadmin::app.admin.tenant_roles.create',
            ],
            [
                'key' => 'tenant-roles.update',
                'name' => 'tenantadmin::app.admin.tenant_roles.update',
            ],
            [
                'key' => 'tenant-roles.destroy',
                'name' => 'tenantadmin::app.admin.tenant_roles.destroy',
            ],
        ],
    ],

    'tenant-admins' => [
        'name' => 'tenantadmin::app.admin.tenant_admins.tenant_admins',
        'sort' => 52,
        'permissions' => [
            [
                'key' => 'tenant-admins.show',
                'name' => 'tenantadmin::app.admin.tenant_admins.show',
            ],
            [
                'key' => 'tenant-admins.create',
                'name' => 'tenantadmin::app.admin.tenant_admins.create',
            ],
            [
                'key' => 'tenant-admins.update',
                'name' => 'tenantadmin::app.admin.tenant_admins.update',
            ],
            [
                'key' => 'tenant-admins.destroy',
                'name' => 'tenantadmin::app.admin.tenant_admins.destroy',
            ],
            [
                'key' => 'tenant-admins.export',
                'name' => 'tenantadmin::app.admin.tenant_admins.export',
            ],
            [
                'key' => 'tenant-admins.import',
                'name' => 'tenantadmin::app.admin.tenant_admins.import',
            ],
        ],
    ],

];
