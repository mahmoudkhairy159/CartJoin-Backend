<?php

declare(strict_types=1);

return [

    'payment-reconciliation' => [
        'name' => 'payment::reconciliation.payment',
        'sort' => 132,
        'permissions' => [
            ['key' => 'payment-reconciliation.show', 'name' => 'payment::reconciliation.show'],
            // BE-3 item 4: admin replay of stored unmatched webhook events.
            ['key' => 'payment-reconciliation.review', 'name' => 'payment::reconciliation.review'],
        ],
    ],

    'payments' => [
        'name' => 'payment::app.acl.payments.payments',
        'sort' => 130,
        'permissions' => [
            ['key' => 'payments.transactions.show', 'name' => 'payment::app.acl.payments.transactions-show'],
            ['key' => 'payments.gateways.manage', 'name' => 'payment::app.acl.payments.gateways-manage'],
            ['key' => 'payments.export', 'name' => 'payment::app.acl.payments.export'],
        ],
    ],

];
