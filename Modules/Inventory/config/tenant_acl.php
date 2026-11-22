<?php

declare(strict_types=1);

/**
 * Tenant-guard ACL keys for the Inventory module.
 *
 * Shape note: this file previously grouped bare key strings under sub-headings
 * (`'inventory' => ['locations' => ['inventory.locations.show', ...]]`) instead
 * of the `name` / `sort` / `permissions` structure every other module uses.
 * The merged catalogue is consumed directly by the permission matrix, so the
 * missing `permissions` array threw on `.map()` and took the whole tenant-role
 * form down before it rendered.
 *
 * The sub-headings carried no data the catalogue could show — they were not
 * rendered anywhere — so the keys are flattened into one group here, matching
 * how every other module exposes itself.
 */
return [
    'inventory' => [
        'name' => 'Inventory',
        // Appended after the highest sort currently in use (285) rather than
        // guessing a position inside the existing grouping.
        'sort' => 290,
        'permissions' => [
            [
                'key' => 'inventory.locations.show',
                'name' => 'Show inventory locations',
            ],
            [
                'key' => 'inventory.locations.create',
                'name' => 'Create inventory locations',
            ],
            [
                'key' => 'inventory.locations.update',
                'name' => 'Update inventory locations',
            ],
            [
                'key' => 'inventory.locations.destroy',
                'name' => 'Delete inventory locations',
            ],
            [
                'key' => 'inventory.balances.show',
                'name' => 'Show inventory balances',
            ],
            [
                'key' => 'inventory.adjustments.show',
                'name' => 'Show inventory adjustments',
            ],
            [
                'key' => 'inventory.adjustments.create',
                'name' => 'Create inventory adjustments',
            ],
            [
                'key' => 'inventory.movements.show',
                'name' => 'Show inventory movements',
            ],
            ['key' => 'inventory.transfers.create', 'name' => 'inventory::transfer.permission'],
        ],
    ],
];
