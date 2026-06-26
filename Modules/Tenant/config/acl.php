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
            [
                'key' => 'tenants.import',
                'name' => 'tenant::app.admin.tenants.import',
            ],
        ],
    ],

];
