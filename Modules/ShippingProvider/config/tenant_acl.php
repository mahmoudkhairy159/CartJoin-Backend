<?php

declare(strict_types=1);

return [
    'shipping-providers' => [
        'name' => 'shippingprovider::app.tenant.shipping_providers.shipping_providers',
        'sort' => 31,
        'permissions' => [
            [
                'key' => 'shipping-providers.show',
                'name' => 'shippingprovider::app.tenant.shipping_providers.show',
            ],
            [
                'key' => 'shipping-providers.enable',
                'name' => 'shippingprovider::app.tenant.shipping_providers.enable',
            ],
            [
                'key' => 'shipping-providers.credentials',
                'name' => 'shippingprovider::app.tenant.shipping_providers.credentials',
            ],
            [
                'key' => 'shipping-providers.reconcile-cod',
                'name' => 'shippingprovider::bosta.remittance-permission',
            ],
            [
                'key' => 'shipping-providers.vendor-labels',
                'name' => 'shippingprovider::app.vendor-label-policy-permission',
            ],
            [
                'key' => 'shipping-providers.destroy',
                'name' => 'shippingprovider::app.tenant.shipping_providers.destroy',
            ],
        ],
    ],
    'shipping-rate-quotes' => [
        'name' => 'shippingprovider::app.tenant.rate_quotes.rate_quotes',
        'sort' => 32,
        'permissions' => [
            [
                'key' => 'shipping-rate-quotes.show',
                'name' => 'shippingprovider::app.tenant.rate_quotes.show',
            ],
            [
                'key' => 'shipping-rate-quotes.create',
                'name' => 'shippingprovider::app.tenant.rate_quotes.create',
            ],
            [
                'key' => 'shipping-rate-quotes.destroy',
                'name' => 'shippingprovider::app.tenant.rate_quotes.destroy',
            ],
        ],
    ],
    'shipping-labels' => [
        'name' => 'shippingprovider::app.tenant.labels.labels',
        'sort' => 33,
        'permissions' => [
            [
                'key' => 'shipping-labels.show',
                'name' => 'shippingprovider::app.tenant.labels.show',
            ],
            [
                'key' => 'shipping-labels.create',
                'name' => 'shippingprovider::app.tenant.labels.create',
            ],
            [
                'key' => 'shipping-labels.destroy',
                'name' => 'shippingprovider::app.tenant.labels.destroy',
            ],
        ],
    ],
];
