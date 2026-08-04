<?php

declare(strict_types=1);

return [

    'refunds' => [
        'name' => 'refund::app.acl.refunds.refunds',
        'sort' => 145,
        'permissions' => [
            ['key' => 'refunds.show', 'name' => 'refund::app.acl.refunds.show'],
        ],
    ],

];
