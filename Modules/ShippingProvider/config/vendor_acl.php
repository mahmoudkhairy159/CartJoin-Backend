<?php

declare(strict_types=1);

/**
 * Vendor-portal ACL tree (vendor-api guard).
 *
 * Merged into the global `vendor-acl` config key by
 * ShippingProviderServiceProvider::registerConfig(). The vendor surface is
 * REQ-048-001's label-purchase capability: list + create, scoped to the
 * vendor's own sub-order shipments in an approved tenant workspace, and gated
 * by the per-provider `vendor_label_purchase_enabled` policy flag.
 */
return [
    'shipping-labels' => [
        'name' => 'shippingprovider::app.vendor.labels.labels',
        'sort' => 34,
        'permissions' => [
            [
                'key' => 'vendor.shipping-labels.show',
                'name' => 'shippingprovider::app.vendor.labels.show',
            ],
            [
                'key' => 'vendor.shipping-labels.create',
                'name' => 'shippingprovider::app.vendor.labels.create',
            ],
        ],
    ],
];
