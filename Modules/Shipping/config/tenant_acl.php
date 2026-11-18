<?php

declare(strict_types=1);

/**
 * Tenant-admin ACL tree (tenant-api guard).
 *
 * Merged into the global `tenant-acl` config key by ShippingServiceProvider.
 */
return [
    'shipping-zones' => [
        'name' => 'shipping::app.tenant.zones.zones',
        'sort' => 34,
        'permissions' => [
            ['key' => 'shipping-zones.show', 'name' => 'shipping::app.tenant.zones.show'],
            ['key' => 'shipping-zones.create', 'name' => 'shipping::app.tenant.zones.create'],
            ['key' => 'shipping-zones.update', 'name' => 'shipping::app.tenant.zones.update'],
            ['key' => 'shipping-zones.destroy', 'name' => 'shipping::app.tenant.zones.destroy'],
        ],
    ],
    'shipping-methods' => [
        'name' => 'shipping::app.tenant.methods.methods',
        'sort' => 35,
        'permissions' => [
            ['key' => 'shipping-methods.show', 'name' => 'shipping::app.tenant.methods.show'],
            ['key' => 'shipping-methods.create', 'name' => 'shipping::app.tenant.methods.create'],
            ['key' => 'shipping-methods.update', 'name' => 'shipping::app.tenant.methods.update'],
            ['key' => 'shipping-methods.destroy', 'name' => 'shipping::app.tenant.methods.destroy'],
        ],
    ],
    'shipping-rates' => [
        'name' => 'shipping::app.tenant.rates.rates',
        'sort' => 36,
        'permissions' => [
            ['key' => 'shipping-rates.show', 'name' => 'shipping::app.tenant.rates.show'],
            ['key' => 'shipping-rates.create', 'name' => 'shipping::app.tenant.rates.create'],
            ['key' => 'shipping-rates.update', 'name' => 'shipping::app.tenant.rates.update'],
            ['key' => 'shipping-rates.destroy', 'name' => 'shipping::app.tenant.rates.destroy'],
        ],
    ],
    'shipments' => [
        'name' => 'shipping::app.tenant.shipments.shipments',
        'sort' => 37,
        'permissions' => [
            ['key' => 'shipments.show', 'name' => 'shipping::app.tenant.shipments.show'],
            ['key' => 'shipments.create', 'name' => 'shipping::app.tenant.shipments.create'],
            ['key' => 'shipments.update', 'name' => 'shipping::app.tenant.shipments.update'],
            ['key' => 'shipments.tracking', 'name' => 'shipping::app.tenant.shipments.tracking'],
            ['key' => 'shipments.events', 'name' => 'shipping::app.tenant.shipments.events'],
            ['key' => 'shipments.retry-fulfillment', 'name' => 'shipping::app.fulfillment.retry_permission'],
            ['key' => 'shipments.confirm-physical', 'name' => 'shipping::app.fulfillment.confirm_physical_permission'],
            ['key' => 'shipments.fulfillment', 'name' => 'shipping::app.fulfillment.permission'],
        ],
    ],
];
