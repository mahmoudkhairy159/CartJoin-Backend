<?php

declare(strict_types=1);

return [

    'promotions' => [
        'name' => 'promotion::app.tenant.promotions.promotions',
        'sort' => 40,
        'permissions' => [
            [
                'key' => 'promotions.show',
                'name' => 'promotion::app.tenant.promotions.show',
            ],
            [
                'key' => 'promotions.create',
                'name' => 'promotion::app.tenant.promotions.create',
            ],
            [
                'key' => 'promotions.update',
                'name' => 'promotion::app.tenant.promotions.update',
            ],
            [
                'key' => 'promotions.destroy',
                'name' => 'promotion::app.tenant.promotions.destroy',
            ],
        ],
    ],

];
