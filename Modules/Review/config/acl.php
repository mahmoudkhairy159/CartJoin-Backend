<?php

declare(strict_types=1);

return [

    'reviews' => [
        'name' => 'review::app.acl.reviews.reviews',
        'sort' => 160,
        'permissions' => [
            ['key' => 'reviews.show', 'name' => 'review::app.acl.reviews.show'],
            ['key' => 'reviews.reject', 'name' => 'review::app.acl.reviews.takedown'],
        ],
    ],

];
