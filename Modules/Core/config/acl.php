<?php

declare(strict_types=1);

return [

    'queue-operations' => [
        'name' => 'core::app.queue_operations.title',
        'sort' => 71,
        'permissions' => [['key' => 'queue-operations.show', 'name' => 'core::app.queue_operations.show']],
    ],

    'configs' => [
        'name' => 'core::app.configs.configs',
        'sort' => 70,
        'permissions' => [
            [
                'key' => 'configs.show',
                'name' => 'core::app.configs.show',
            ],
            [
                'key' => 'configs.update',
                'name' => 'core::app.configs.update',
            ],
        ],
    ],

    'tags' => [
        'name' => 'core::app.tags.tags',
        'sort' => 2,
        'permissions' => [
            [
                'key' => 'tags.show',
                'name' => 'core::app.tags.show',
            ],
            [
                'key' => 'tags.create',
                'name' => 'core::app.tags.create',
            ],
            [
                'key' => 'tags.update',
                'name' => 'core::app.tags.update',
            ],
            [
                'key' => 'tags.destroy',
                'name' => 'core::app.tags.destroy',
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
            [
                'key' => 'colors.create',
                'name' => 'core::app.colors.create',
            ],
            [
                'key' => 'colors.update',
                'name' => 'core::app.colors.update',
            ],
            [
                'key' => 'colors.destroy',
                'name' => 'core::app.colors.destroy',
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

    // REQ-022-005: dedicated permission gating presigned S3 upload-URL
    // generation. Presigned uploads are not tied to one entity (colors,
    // tags, products all share the endpoint), so a generic 'uploads'
    // resource key models the grant honestly.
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
