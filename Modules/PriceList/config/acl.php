<?php

declare(strict_types=1);

return [
    'user-groups' => [
        'name' => 'pricelist::app.admin.user_groups.user_groups',
        'sort' => 80,
        'permissions' => [
            ['key' => 'user_groups.show', 'name' => 'pricelist::app.admin.user_groups.show'],
        ],
    ],
    'price-lists' => [
        'name' => 'pricelist::app.admin.price_lists.price_lists',
        'sort' => 81,
        'permissions' => [
            ['key' => 'price_lists.show', 'name' => 'pricelist::app.admin.price_lists.show'],
        ],
    ],
];
