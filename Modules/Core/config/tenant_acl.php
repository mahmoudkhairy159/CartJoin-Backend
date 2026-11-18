<?php

declare(strict_types=1);

return [

    'configs' => [
        'name' => 'core::app.configs.configs',
        'sort' => 69,
        'permissions' => [
            [
                'key' => 'configs.show',
                'name' => 'core::app.configs.show',
            ],
        ],
    ],

    'tags' => [
        'name' => 'core::app.tags.tags',
        'sort' => 70,
        'permissions' => [
            [
                'key' => 'tags.show',
                'name' => 'core::app.tags.show',
            ],
        ],
    ],

    'colors' => [
        'name' => 'core::app.colors.colors',
        'sort' => 71,
        'permissions' => [
            [
                'key' => 'colors.show',
                'name' => 'core::app.colors.show',
            ],
        ],
    ],

    'import-templates' => [
        'name' => 'core::app.import-templates.import-templates',
        'sort' => 72,
        'permissions' => [
            [
                'key' => 'import-templates.show',
                'name' => 'core::app.import-templates.show',
            ],
        ],
    ],

    // REQ-022-005: tenant-surface mirror of the admin 'uploads.generate'
    // permission. Presigned upload-URL generation is gated on the tenant
    // surface too, per Constitution Principle IV (guard AND permission).
    'uploads' => [
        'name' => 'core::app.uploads.uploads',
        'sort' => 73,
        'permissions' => [
            [
                'key' => 'uploads.generate',
                'name' => 'core::app.uploads.generate',
            ],
        ],
    ],

];
