<?php

declare(strict_types=1);

return [

    'refund-reconciliation' => [
        'name' => 'payment::reconciliation.refund',
        'sort' => 146,
        'permissions' => [
            ['key' => 'refund-reconciliation.show', 'name' => 'payment::reconciliation.show'],
            ['key' => 'refund-reconciliation.review', 'name' => 'payment::reconciliation.review'],
            ['key' => 'refund-reconciliation.retry', 'name' => 'payment::reconciliation.retry'],
        ],
    ],

    'refunds' => [
        'name' => 'refund::app.tenant-acl.refunds.refunds',
        'sort' => 145,
        'permissions' => [
            ['key' => 'refunds.show', 'name' => 'refund::app.tenant-acl.refunds.show'],
            ['key' => 'refunds.create', 'name' => 'refund::app.tenant-acl.refunds.create'],
            ['key' => 'refunds.settle', 'name' => 'refund::app.tenant-acl.refunds.settle'],
            ['key' => 'refunds.self-settle', 'name' => 'refund::app.tenant-acl.refunds.self-settle'],
            ['key' => 'refunds.withdraw', 'name' => 'refund::app.tenant-acl.refunds.withdraw'],
        ],
    ],

];
