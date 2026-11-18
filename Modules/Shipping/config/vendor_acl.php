<?php

declare(strict_types=1);

/**
 * Vendor-portal ACL tree (vendor-api guard).
 *
 * Merged into the global `vendor-acl` config key by ShippingServiceProvider.
 * Vendor admins create shipments for their own sub-orders (orders containing
 * their products in the active tenant) and manage tracking + events.
 */
return [
    'vendor_shipments' => [
        'name' => 'shipping::app.vendor.shipments.shipments',
        'sort' => 40,
        'permissions' => [
            ['key' => 'vendor.shipments.show', 'name' => 'shipping::app.vendor.shipments.show'],
            ['key' => 'vendor.shipments.create', 'name' => 'shipping::app.vendor.shipments.create'],
            ['key' => 'vendor.shipments.tracking', 'name' => 'shipping::app.vendor.shipments.tracking'],
            ['key' => 'vendor.shipments.events', 'name' => 'shipping::app.vendor.shipments.events'],
            ['key' => 'vendor.shipments.fulfillment', 'name' => 'shipping::app.fulfillment.permission'],
        ],
    ],
];
