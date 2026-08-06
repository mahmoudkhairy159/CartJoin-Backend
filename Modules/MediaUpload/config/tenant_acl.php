<?php

return [
    'media' => [
        'name' => 'mediaupload::app.tenant.media',
        'sort' => 90,
        'permissions' => [
            ['key' => 'media.show', 'name' => 'mediaupload::app.tenant.show'],
            ['key' => 'media.upload', 'name' => 'mediaupload::app.tenant.upload'],
            ['key' => 'media.delete', 'name' => 'mediaupload::app.tenant.delete'],
        ],
    ],
];
