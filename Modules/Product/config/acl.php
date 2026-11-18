<?php

declare(strict_types=1);

return [

    'catalog' => [
        'name' => 'product::app.acl.catalog',
        'sort' => 40,
        'permissions' => [
            ['key' => 'catalog.products.show', 'name' => 'product::app.acl.products.show'],
            ['key' => 'catalog.products.create', 'name' => 'product::app.acl.products.create'],
            ['key' => 'catalog.products.update', 'name' => 'product::app.acl.products.update'],
            ['key' => 'catalog.products.destroy', 'name' => 'product::app.acl.products.destroy'],
            ['key' => 'catalog.products.publish', 'name' => 'product::app.acl.products.publish'],
            ['key' => 'catalog.products.export', 'name' => 'product::app.acl.products.export'],
            ['key' => 'catalog.products.import', 'name' => 'product::app.acl.products.import'],
            ['key' => 'catalog.attributes.manage', 'name' => 'product::app.acl.attributes.manage'],
        ],
    ],

];
