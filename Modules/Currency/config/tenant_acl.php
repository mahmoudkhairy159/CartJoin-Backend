<?php

declare(strict_types=1);

return [
    'currencies' => [
        'name' => 'currency::app.admin.currencies.currencies',
        'sort' => 10,
        'permissions' => [
            [
                'key' => 'currencies.show',
                'name' => 'currency::app.admin.currencies.show',
            ],
        ],
    ],
];
