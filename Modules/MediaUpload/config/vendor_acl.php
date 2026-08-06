<?php

return [
    'media' => [
        'name' => 'mediaupload::app.vendor.media',
        'sort' => 90,
        'permissions' => [
            ['key' => 'media.show', 'name' => 'mediaupload::app.vendor.show'],
            ['key' => 'media.upload', 'name' => 'mediaupload::app.vendor.upload'],
            ['key' => 'media.delete', 'name' => 'mediaupload::app.vendor.delete'],
        ],
    ],
];
