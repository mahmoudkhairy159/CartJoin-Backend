<?php

declare(strict_types=1);

return [
    'shipping-providers' => [
        'name' => 'shippingprovider::app.admin.shipping_providers.shipping_providers',
        'sort' => 80,
        'permissions' => [
            [
                'key' => 'shipping-providers.show',
                'name' => 'shippingprovider::app.admin.shipping_providers.show',
            ],
            [
                'key' => 'shipping-providers.show-cod-statements',
                'name' => 'shippingprovider::statement-exceptions.permission',
            ],
            [
                'key' => 'shipping-providers.create',
                'name' => 'shippingprovider::app.admin.shipping_providers.create',
            ],
            [
                'key' => 'shipping-providers.update',
                'name' => 'shippingprovider::app.admin.shipping_providers.update',
            ],
            [
                'key' => 'shipping-providers.destroy',
                'name' => 'shippingprovider::app.admin.shipping_providers.destroy',
            ],
        ],
    ],
];
