<?php

declare(strict_types=1);

return [
    'roles' => [
        'name' => 'admin::app.roles.roles',
        'sort' => 10,
        'permissions' => [
            [
                'key' => 'roles.show',
                'name' => 'admin::app.roles.show',
            ],
            [
                'key' => 'roles.create',
                'name' => 'admin::app.roles.create',
            ],
            [
                'key' => 'roles.update',
                'name' => 'admin::app.roles.update',
            ],
            [
                'key' => 'roles.destroy',
                'name' => 'admin::app.roles.destroy',
            ],
        ],
    ],
    'admins' => [
        'name' => 'admin::app.admins.admins',
        'sort' => 11,
        'permissions' => [
            [
                'key' => 'admins.show',
                'name' => 'admin::app.admins.show',
            ],
            [
                'key' => 'admins.create',
                'name' => 'admin::app.admins.create',
            ],
            [
                'key' => 'admins.update',
                'name' => 'admin::app.admins.update',
            ],
            [
                'key' => 'admins.destroy',
                'name' => 'admin::app.admins.destroy',
            ],
            [
                'key' => 'admins.deactivate',
                'name' => 'admin::app.admins.deactivate',
            ],
            [
                'key' => 'admins.reactivate',
                'name' => 'admin::app.admins.reactivate',
            ],
            [
                'key' => 'admins.export',
                'name' => 'admin::app.admins.export',
            ],
            [
                'key' => 'admins.import',
                'name' => 'admin::app.admins.import',
            ],
        ],
    ],

];
