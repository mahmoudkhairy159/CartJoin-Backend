<?php

return [

    // REQ-022-005: tenant-surface mirror of the admin 'uploads.generate'
    // permission. Presigned upload-URL generation is gated on the tenant
    // surface too, per Constitution Principle IV (guard AND permission).
    'uploads' => [
        'name' => 'core::app.uploads.uploads',
        'sort' => 72,
        'permissions' => [
            [
                'key' => 'uploads.generate',
                'name' => 'core::app.uploads.generate',
            ],
        ],
    ],

];
