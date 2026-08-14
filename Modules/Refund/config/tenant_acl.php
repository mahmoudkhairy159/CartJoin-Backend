<?php

declare(strict_types=1);

return [

    'refunds' => [
        'name' => 'refund::app.tenant-acl.refunds.refunds',
        'sort' => 145,
        'permissions' => [
            ['key' => 'refunds.show', 'name' => 'refund::app.tenant-acl.refunds.show'],
            ['key' => 'refunds.create', 'name' => 'refund::app.tenant-acl.refunds.create'],
            ['key' => 'refunds.settle', 'name' => 'refund::app.tenant-acl.refunds.settle'],
            ['key' => 'refunds.withdraw', 'name' => 'refund::app.tenant-acl.refunds.withdraw'],
        ],
    ],

];
