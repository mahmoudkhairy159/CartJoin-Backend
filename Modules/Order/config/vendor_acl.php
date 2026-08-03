<?php

declare(strict_types=1);

return [

    'orders' => [
        'name' => 'order::app.vendor-acl.orders.orders',
        'sort' => 100,
        'permissions' => [
            ['key' => 'orders.show', 'name' => 'order::app.vendor-acl.orders.show'],
            ['key' => 'orders.update_status', 'name' => 'order::app.vendor-acl.orders.update-status'],
        ],
    ],

];
