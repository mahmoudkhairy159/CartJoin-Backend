<?php

declare(strict_types=1);

return [
    'brands' => [
        'name' => 'brand::app.brands.brands',
        'sort' => 30,
        'permissions' => [
            [
                'key' => 'brands.show',
                'name' => 'brand::app.brands.show',
            ],
            [
                'key' => 'brands.create',
                'name' => 'brand::app.brands.create',
            ],
            [
                'key' => 'brands.update',
                'name' => 'brand::app.brands.update',
            ],
            [
                'key' => 'brands.destroy',
                'name' => 'brand::app.brands.destroy',
            ],
            [
                'key' => 'brands.export',
                'name' => 'brand::app.brands.export',
            ],
        ],
    ],
];
