<?php

return [
    'media' => [
        'name' => 'mediaupload::app.admin.media',
        'sort' => 90,
        'permissions' => [
            ['key' => 'media.show', 'name' => 'mediaupload::app.admin.show'],
            ['key' => 'media.quota-config', 'name' => 'mediaupload::app.admin.quota-config'],
            ['key' => 'media.abuse-takedown', 'name' => 'mediaupload::app.admin.abuse-takedown'],
        ],
    ],
];
