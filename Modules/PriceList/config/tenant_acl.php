<?php

declare(strict_types=1);

return [
    'user-groups' => [
        'name' => 'pricelist::app.tenant.user_groups.user_groups',
        'sort' => 40,
        'permissions' => [
            ['key' => 'user_groups.show', 'name' => 'pricelist::app.tenant.user_groups.show'],
            ['key' => 'user_groups.create', 'name' => 'pricelist::app.tenant.user_groups.create'],
            ['key' => 'user_groups.update', 'name' => 'pricelist::app.tenant.user_groups.update'],
            ['key' => 'user_groups.destroy', 'name' => 'pricelist::app.tenant.user_groups.destroy'],
            ['key' => 'user_groups.manage_members', 'name' => 'pricelist::app.tenant.user_groups.manage_members'],
        ],
    ],
    'price-lists' => [
        'name' => 'pricelist::app.tenant.price_lists.price_lists',
        'sort' => 41,
        'permissions' => [
            ['key' => 'price_lists.show', 'name' => 'pricelist::app.tenant.price_lists.show'],
            ['key' => 'price_lists.create', 'name' => 'pricelist::app.tenant.price_lists.create'],
            ['key' => 'price_lists.update', 'name' => 'pricelist::app.tenant.price_lists.update'],
            ['key' => 'price_lists.destroy', 'name' => 'pricelist::app.tenant.price_lists.destroy'],
            ['key' => 'price_lists.manage_items', 'name' => 'pricelist::app.tenant.price_lists.manage_items'],
            ['key' => 'price_lists.publish', 'name' => 'pricelist::app.tenant.price_lists.publish'],
            ['key' => 'price_lists.manage_contracts', 'name' => 'pricelist::contracts.manage'],
        ],
    ],
];
