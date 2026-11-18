<?php

declare(strict_types=1);

return [
    'banners' => [
        'name' => 'banner::app.banners.banners',
        'sort' => 40,
        'permissions' => [
            [
                'key' => 'banners.show',
                'name' => 'banner::app.banners.show',
            ],
            [
                'key' => 'banners.create',
                'name' => 'banner::app.banners.create',
            ],
            [
                'key' => 'banners.update',
                'name' => 'banner::app.banners.update',
            ],
            [
                'key' => 'banners.destroy',
                'name' => 'banner::app.banners.destroy',
            ],
        ],
    ],
];
