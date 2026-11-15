<?php

declare(strict_types=1);

return [
    'import-templates' => [
        'import-templates' => 'Import Templates',
        'show' => 'View Import Templates',
        'not-found' => 'Import template not found.',
        'file-missing' => 'Import template file is missing on the server.',
    ],
    'configs' => [
        'configs' => 'Configs',
        'show' => 'Show Configs',
        'update' => 'update a Config',
        'updated-successfully' => 'Config updated successfully',
        'updated-failed' => 'Config updated failed',
        'unknown-key' => 'The config key ":key" is not registered.',
    ],
    'tags' => [
        'tags' => 'Tags',
        'show' => 'Show Tags',
        'create' => 'create a Tag',
        'update' => 'update a Tag',
        'destroy' => 'delete a Tag',
        'created-successfully' => 'Tag created successfully',
        'updated-successfully' => 'Tag updated successfully',
        'deleted-successfully' => 'Tag deleted successfully',
        'created-failed' => 'Tag created failed',
        'updated-failed' => 'Tag updated failed',
        'deleted-failed' => 'Tag deleted failed',
    ],

    'weekdays' => [
        'sunday' => 'Sunday',
        'monday' => 'Monday',
        'tuesday' => 'Tuesday',
        'wednesday' => 'Wednesday',
        'thursday' => 'Thursday',
        'friday' => 'Friday',
        'saturday' => 'Saturday',
    ],

    'colors' => [
        'colors' => 'Colors',
        'show' => 'Show Colors',
        'create' => 'Create New Color',
        'update' => 'Update Color',
        'destroy' => 'Permanently Delete Color',
        'created-successfully' => 'Color created successfully',
        'updated-successfully' => 'Color updated successfully',
        'deleted-successfully' => 'Color deleted successfully',
        'created-failed' => 'Failed to create color',
        'updated-failed' => 'Failed to update color',
        'deleted-failed' => 'Failed to delete color',
    ],

    'uploads' => [
        'uploads' => 'Uploads',
        'generate' => 'Generate Presigned Upload URL',
    ],

    'vendor-acl' => [
        'colors' => [
            'label' => 'Vendor Colors',
            'show' => 'View Colors',
        ],
        'tags' => [
            'label' => 'Vendor Tags',
            'show' => 'View Tags',
        ],
        'configs' => [
            'label' => 'Vendor Configs',
            'show' => 'View Storefront Configs',
        ],
        'uploads' => [
            'label' => 'Vendor Uploads',
            'generate' => 'Generate Presigned Upload URL',
        ],
    ],

    'support-tickets' => [
        // moved to the Modules/SupportTicket module
    ],
];
