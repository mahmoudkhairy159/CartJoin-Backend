<?php

return [
    'my-tenant-management' => [
        'name' => 'tenant::app.tenant.my-tenant-management.my-tenant-management',
        'sort' => 10,
        'permissions' => [
            [
                'key' => 'my-tenant-management.show',
                'name' => 'tenant::app.tenant.my-tenant-management.show',
            ],
            [
                'key' => 'my-tenant-management.store',
                'name' => 'tenant::app.tenant.my-tenant-management.store',
            ],
            [
                'key' => 'my-tenant-management.update',
                'name' => 'tenant::app.tenant.my-tenant-management.update',
            ],
            [
                'key' => 'my-tenant-management.update-working-hours',
                'name' => 'tenant::app.tenant.my-tenant-management.update-working-hours',
            ],
            [
                'key' => 'my-tenant-management.update-owners',
                'name' => 'tenant::app.tenant.my-tenant-management.update-owners',
            ],
            [
                'key' => 'my-tenant-management.destroy',
                'name' => 'tenant::app.tenant.my-tenant-management.destroy',
            ],

        ],
    ],

    'roles' => [
        'name' => 'tenant::app.tenant.roles.roles',
        'sort' => 11,
        'permissions' => [
            [
                'key' => 'roles.show',
                'name' => 'tenant::app.tenant.roles.show',
            ],
            [
                'key' => 'tenant-roles.show',
                'name' => 'tenant::app.tenant.tenant-roles.show',
            ],
        ],
    ],

    'tenant-admins' => [
        'name' => 'tenant::app.tenant.tenant_admins.tenant_admins',
        'sort' => 12,
        'permissions' => [
            [
                'key' => 'tenant-admins.show',
                'name' => 'tenant::app.tenant.tenant_admins.show',
            ],
            [
                'key' => 'tenant-admins.create',
                'name' => 'tenant::app.tenant.tenant_admins.create',
            ],
            [
                'key' => 'tenant-admins.update',
                'name' => 'tenant::app.tenant.tenant_admins.update',
            ],
            [
                'key' => 'tenant-admins.destroy',
                'name' => 'tenant::app.tenant.tenant_admins.destroy',
            ],
            [
                'key' => 'tenant-admins.export',
                'name' => 'tenant::app.tenant.tenant_admins.export',
            ],
        ],
    ],

    'tenant-contracts' => [
        'name' => 'tenant::app.tenant.tenant-contracts.tenant-contracts',
        'sort' => 13,
        'permissions' => [
            [
                'key' => 'tenant-contracts.index',
                'name' => 'tenant::app.tenant.tenant-contracts.index',
            ],
            [
                'key' => 'tenant-contracts.show',
                'name' => 'tenant::app.tenant.tenant-contracts.show',
            ],
        ],
    ],

];
