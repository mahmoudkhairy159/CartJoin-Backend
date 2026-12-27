<?php

declare(strict_types=1);

return [
    'intro' => 'CartJoin connects shoppers, store operators, vendors and platform administrators through a shared marketplace API.',
    'status' => 'API responding',
    'surfaces' => [
        'user' => ['name' => 'Storefront', 'description' => 'Catalog, cart, checkout, orders and wallet.'],
        'tenant' => ['name' => 'Tenant', 'description' => 'Store catalog, orders and content management.'],
        'vendor' => ['name' => 'Vendor', 'description' => 'Products, inventory, settlements and payouts.'],
        'admin' => ['name' => 'Admin', 'description' => 'Store accounts, finance and platform reports.'],
    ],
    'modules' => 'Modular architecture',
    'guards' => '4 JWT guards',
    'tenancy' => 'Shared database with tenant isolation',
    'credit' => 'Built by Mahmoud Khairy',
];
