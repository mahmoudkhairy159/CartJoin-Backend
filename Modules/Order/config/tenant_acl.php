<?php

declare(strict_types=1);

return [

    'orders' => [
        'name' => 'order::app.tenant-acl.orders.orders',
        'sort' => 100,
        'permissions' => [
            ['key' => 'orders.show', 'name' => 'order::app.tenant-acl.orders.show'],
            ['key' => 'orders.update_status', 'name' => 'order::app.tenant-acl.orders.update-status'],
            ['key' => 'orders.cancel', 'name' => 'order::app.tenant-acl.orders.cancel'],
            ['key' => 'orders.amend', 'name' => 'order::amendments.permission'],
            ['key' => 'orders.add_note', 'name' => 'order::app.tenant-acl.orders.add-note'],
            ['key' => 'orders.export', 'name' => 'order::app.tenant-acl.orders.export'],
        ],
    ],

];
