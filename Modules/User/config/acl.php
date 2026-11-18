<?php

declare(strict_types=1);

return [
    'users' => [
        'name' => 'user::app.users.users',
        'sort' => 60,
        'permissions' => [
            [
                'key' => 'users.show',
                'name' => 'user::app.users.show',
            ],
            [
                'key' => 'users.create',
                'name' => 'user::app.users.create',
            ],
            [
                'key' => 'users.update',
                'name' => 'user::app.users.update',
            ],
            [
                'key' => 'users.destroy',
                'name' => 'user::app.users.destroy',
            ],
            [
                'key' => 'users.export',
                'name' => 'user::app.users.export',
            ],
            [
                'key' => 'users.import',
                'name' => 'user::app.users.import',
            ],
        ],
    ],

];
