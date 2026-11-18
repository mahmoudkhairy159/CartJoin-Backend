<?php

declare(strict_types=1);

return [

    'categories' => [
        'name' => 'category::app.categories.categories',
        'sort' => 30,
        'permissions' => [
            [
                'key' => 'categories.show',
                'name' => 'category::app.categories.show',
            ],
            [
                'key' => 'categories.export',
                'name' => 'category::app.categories.export',
            ],
            [
                'key' => 'categories.create',
                'name' => 'category::app.categories.create',
            ],
            [
                'key' => 'categories.update',
                'name' => 'category::app.categories.update',
            ],
            [
                'key' => 'categories.destroy',
                'name' => 'category::app.categories.destroy',
            ],
        ],
    ],

];
