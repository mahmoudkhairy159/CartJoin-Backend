<?php

declare(strict_types=1);

return [
    'flash-sales' => [
        'name' => 'flashsale::app.admin.flash_sales.flash_sales',
        'sort' => 70,
        'permissions' => [
            [
                'key' => 'flash-sales.show',
                'name' => 'flashsale::app.admin.flash_sales.show',
            ],
            [
                'key' => 'flash-sales.update',
                'name' => 'flashsale::app.admin.flash_sales.update',
            ],
            [
                'key' => 'flash-sales.moderate',
                'name' => 'flashsale::app.admin.flash_sales.moderate',
            ],
        ],
    ],
];
