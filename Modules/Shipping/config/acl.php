<?php

declare(strict_types=1);

/**
 * Platform-admin ACL tree (admin-api guard).
 *
 * Merged into the global `acl` config key by ShippingServiceProvider.
 * The admin surface is read-only cross-tenant shipment oversight.
 */
return [
    'shipments' => [
        'name' => 'shipping::app.admin.shipments.shipments',
        'sort' => 81,
        'permissions' => [
            [
                'key' => 'shipments.show',
                'name' => 'shipping::app.admin.shipments.show',
            ],
        ],
    ],
];
