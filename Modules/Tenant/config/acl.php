<?php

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
        ],
    ],

    'tenant-roles' => [
        'name' => 'tenant::app.admin.tenant_roles.roles',
        'sort' => 51,
        'permissions' => [
            [
                'key' => 'tenant-roles.show',
                'name' => 'tenant::app.admin.tenant_roles.show',
            ],
            [
                'key' => 'tenant-roles.create',
                'name' => 'tenant::app.admin.tenant_roles.create',
            ],
            [
                'key' => 'tenant-roles.update',
                'name' => 'tenant::app.admin.tenant_roles.update',
            ],
            [
                'key' => 'tenant-roles.destroy',
                'name' => 'tenant::app.admin.tenant_roles.destroy',
            ],
        ],
    ],

    'tenant-admins' => [
        'name' => 'tenant::app.admin.tenant_admins.tenant_admins',
        'sort' => 52,
        'permissions' => [
            [
                'key' => 'tenant-admins.show',
                'name' => 'tenant::app.admin.tenant_admins.show',
            ],
            [
                'key' => 'tenant-admins.create',
                'name' => 'tenant::app.admin.tenant_admins.create',
            ],
            [
                'key' => 'tenant-admins.update',
                'name' => 'tenant::app.admin.tenant_admins.update',
            ],
            [
                'key' => 'tenant-admins.destroy',
                'name' => 'tenant::app.admin.tenant_admins.destroy',
            ],
            [
                'key' => 'tenant-admins.export',
                'name' => 'tenant::app.admin.tenant_admins.export',
            ],
        ],
    ],

    'tenant-contracts' => [
        'name' => 'tenant::app.admin.tenant-contracts.tenant-contracts',
        'sort' => 53,
        'permissions' => [
            [
                'key' => 'tenant-contracts.index',
                'name' => 'tenant::app.admin.tenant-contracts.index',
            ],
            [
                'key' => 'tenant-contracts.show',
                'name' => 'tenant::app.admin.tenant-contracts.show',
            ],
            [
                'key' => 'tenant-contracts.create',
                'name' => 'tenant::app.admin.tenant-contracts.create',
            ],
            [
                'key' => 'tenant-contracts.update',
                'name' => 'tenant::app.admin.tenant-contracts.update',
            ],
            [
                'key' => 'tenant-contracts.destroy',
                'name' => 'tenant::app.admin.tenant-contracts.destroy',
            ],
        ],
    ],

];
