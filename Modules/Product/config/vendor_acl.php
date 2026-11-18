<?php

declare(strict_types=1);

return [

    'products' => [
        'name' => 'product::app.acl.vendor_products.label',
        'sort' => 10,
        'permissions' => [
            ['key' => 'vendor.products.show', 'name' => 'product::app.acl.vendor_products.show'],
            ['key' => 'vendor.products.create', 'name' => 'product::app.acl.vendor_products.create'],
            ['key' => 'vendor.products.update', 'name' => 'product::app.acl.vendor_products.update'],
            ['key' => 'vendor.products.destroy', 'name' => 'product::app.acl.vendor_products.destroy'],
            ['key' => 'vendor.products.submit', 'name' => 'product::app.acl.vendor_products.submit'],
        ],
    ],

];
