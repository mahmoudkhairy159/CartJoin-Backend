<?php

return [
    'name' => 'MediaUpload',
    'disk' => env('MEDIA_UPLOAD_DISK', 's3'),
    'default_quota_bytes' => 1073741824,
    'orphan_ttl_minutes' => 1440,
    'variants' => [
        'thumb' => 160,
        'medium' => 640,
        'large' => 1280,
    ],
    'allowed_mime_types' => [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp',
        'application/pdf',
    ],
];
