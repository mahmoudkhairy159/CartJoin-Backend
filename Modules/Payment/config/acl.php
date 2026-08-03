<?php

declare(strict_types=1);

return [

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
