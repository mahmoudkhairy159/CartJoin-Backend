<?php

declare(strict_types=1);

return [

    'orders' => [
        'name' => 'order::app.acl.orders.orders',
        'sort' => 100,
        'permissions' => [
            ['key' => 'orders.show', 'name' => 'order::app.acl.orders.show'],
        ],
    ],

];
