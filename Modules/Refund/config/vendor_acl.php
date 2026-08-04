<?php

declare(strict_types=1);

return [

    'refunds' => [
        'name' => 'refund::app.vendor-acl.refunds.refunds',
        'sort' => 145,
        'permissions' => [
            ['key' => 'refunds.show', 'name' => 'refund::app.vendor-acl.refunds.show'],
        ],
    ],

];
