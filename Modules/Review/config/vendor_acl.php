<?php

declare(strict_types=1);

return [

    'reviews' => [
        'name' => 'review::app.vendor-acl.reviews.reviews',
        'sort' => 160,
        'permissions' => [
            ['key' => 'reviews.show', 'name' => 'review::app.vendor-acl.reviews.show'],
            ['key' => 'reviews.respond', 'name' => 'review::app.vendor-acl.reviews.respond'],
        ],
    ],

];
