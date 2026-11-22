<?php

declare(strict_types=1);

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
            [
                'key' => 'tenant-admins.assign-branches',
                'name' => 'tenant::branch.assign-staff',
            ],

        ],
    ],

    'tenant-branches' => [
        'name' => 'tenant::branch.permissions.name',
        'sort' => 11,
        'permissions' => [
            ['key' => 'tenant-branches.show', 'name' => 'tenant::branch.permissions.show'],
            ['key' => 'tenant-branches.create', 'name' => 'tenant::branch.permissions.create'],
            ['key' => 'tenant-branches.update', 'name' => 'tenant::branch.permissions.update'],
            ['key' => 'tenant-branches.destroy', 'name' => 'tenant::branch.permissions.destroy'],
            ['key' => 'tenant-branches.lifecycle', 'name' => 'tenant::branch.permissions.lifecycle'],
        ],
    ],

];
