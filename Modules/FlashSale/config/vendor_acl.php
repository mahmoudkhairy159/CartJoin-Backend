<?php

declare(strict_types=1);

return [
    'flash-sales' => [
        'name' => 'flashsale::app.tenant.flash_sales.flash_sales',
        'sort' => 30,
        'permissions' => [
            ['key' => 'flash-sales.show', 'name' => 'flashsale::app.tenant.flash_sales.show'],
            ['key' => 'flash-sales.propose', 'name' => 'flashsale::marketplace.propose'],
        ],
    ],
];
