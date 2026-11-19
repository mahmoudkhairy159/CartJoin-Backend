<?php

declare(strict_types=1);

return [

    'refund-reconciliation' => [
        'name' => 'payment::reconciliation.refund',
        'sort' => 146,
        'permissions' => [
            ['key' => 'refund-reconciliation.show', 'name' => 'payment::reconciliation.show'],
        ],
    ],

    'refunds' => [
        'name' => 'refund::app.acl.refunds.refunds',
        'sort' => 145,
        'permissions' => [
            ['key' => 'refunds.show', 'name' => 'refund::app.acl.refunds.show'],
        ],
    ],

];
