<?php

declare(strict_types=1);

return [
    'flash-sales' => [
        'name' => 'flashsale::app.tenant.flash_sales.flash_sales',
        'sort' => 30,
        'permissions' => [
            [
                'key' => 'flash-sales.show',
                'name' => 'flashsale::app.tenant.flash_sales.show',
            ],
            [
                'key' => 'flash-sales.create',
                'name' => 'flashsale::app.tenant.flash_sales.create',
            ],
            [
                'key' => 'flash-sales.update',
                'name' => 'flashsale::app.tenant.flash_sales.update',
            ],
            [
                'key' => 'flash-sales.destroy',
                'name' => 'flashsale::app.tenant.flash_sales.destroy',
            ],
            [
                'key' => 'flash-sales.activate',
                'name' => 'flashsale::app.tenant.flash_sales.activate',
            ],
            [
                'key' => 'flash-sales.end',
                'name' => 'flashsale::app.tenant.flash_sales.end',
            ],
            [
                'key' => 'flash-sales.cancel',
                'name' => 'flashsale::app.tenant.flash_sales.cancel',
            ],
            ['key' => 'flash-sales.approve-proposals', 'name' => 'flashsale::marketplace.approve_proposals'],
        ],
    ],
];
