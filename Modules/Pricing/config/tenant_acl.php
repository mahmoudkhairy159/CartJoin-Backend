<?php

declare(strict_types=1);

return [
    'pricing' => [
        'name' => 'pricing::app.product-price.pricing',
        'sort' => 60,
        'permissions' => [
            ['key' => 'pricing.product-prices.show', 'name' => 'pricing::app.product-price.show'],
            ['key' => 'pricing.product-prices.create', 'name' => 'pricing::app.product-price.create'],
            ['key' => 'pricing.product-prices.update', 'name' => 'pricing::app.product-price.update'],
            ['key' => 'pricing.product-prices.destroy', 'name' => 'pricing::app.product-price.destroy'],
        ],
    ],
];
