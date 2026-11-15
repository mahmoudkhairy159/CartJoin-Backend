<?php

declare(strict_types=1);

return [

    // REQ-062-005: Core vendor permission catalog. Mirrors the canonical
    // grouped form used by Modules/Product/config/vendor_acl.php and
    // Modules/Brand/config/vendor_acl.php. Merged into the platform
    // 'vendor-acl' config key by CoreServiceProvider::registerConfig().

    'colors' => [
        'name' => 'core::app.vendor-acl.colors.label',
        'sort' => 70,
        'permissions' => [
            [
                'key' => 'vendor.colors.show',
                'name' => 'core::app.vendor-acl.colors.show',
            ],
        ],
    ],

    'tags' => [
        'name' => 'core::app.vendor-acl.tags.label',
        'sort' => 71,
        'permissions' => [
            [
                'key' => 'vendor.tags.show',
                'name' => 'core::app.vendor-acl.tags.show',
            ],
        ],
    ],

    'configs' => [
        'name' => 'core::app.vendor-acl.configs.label',
        'sort' => 72,
        'permissions' => [
            [
                'key' => 'vendor.configs.show',
                'name' => 'core::app.vendor-acl.configs.show',
            ],
        ],
    ],

    'uploads' => [
        'name' => 'core::app.vendor-acl.uploads.label',
        'sort' => 73,
        'permissions' => [
            [
                'key' => 'vendor.uploads.generate',
                'name' => 'core::app.vendor-acl.uploads.generate',
            ],
        ],
    ],

];
