<?php

declare(strict_types=1);

return [

    'inventory' => [
        'name' => 'inventory::app.vendor-acl.inventory.inventory',
        'sort' => 155,
        'permissions' => [
            ['key' => 'inventory.balances.show', 'name' => 'inventory::app.vendor-acl.inventory.balances-show'],
            ['key' => 'inventory.adjustments.create', 'name' => 'inventory::app.vendor-acl.inventory.adjustments-create'],
        ],
    ],

];
