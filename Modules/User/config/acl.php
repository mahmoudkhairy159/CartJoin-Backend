<?php

declare(strict_types=1);

return [
    'users' => [
        'name' => 'user::app.users.users',
        'sort' => 60,
        'permissions' => [
            ['key' => 'users.erase', 'name' => 'Erase closed customer profile / محو ملف حساب العميل المغلق'],
            ['key' => 'users.merge', 'name' => 'Resolve proved duplicate accounts / معالجة الحسابات المكررة المثبتة'],
            ['key' => 'users.duplicate_review', 'name' => 'Review duplicate customer cases / مراجعة حالات الحسابات المكررة'],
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
