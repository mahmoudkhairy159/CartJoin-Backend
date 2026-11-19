<?php

declare(strict_types=1);

return [

    'payment-reconciliation' => [
        'name' => 'payment::reconciliation.payment',
        'sort' => 132,
        'permissions' => [
            ['key' => 'payment-reconciliation.show', 'name' => 'payment::reconciliation.show'],
            ['key' => 'payment-reconciliation.review', 'name' => 'payment::reconciliation.review'],
        ],
    ],

    'payment-gateways' => [
        'name' => 'payment::app.tenant-acl.payment-gateways.payment-gateways',
        'sort' => 120,
        'permissions' => [
            ['key' => 'payment-gateways.show', 'name' => 'payment::app.tenant-acl.payment-gateways.show'],
            ['key' => 'payment-gateways.create', 'name' => 'payment::app.tenant-acl.payment-gateways.create'],
            ['key' => 'payment-gateways.update', 'name' => 'payment::app.tenant-acl.payment-gateways.update'],
            ['key' => 'payment-gateways.destroy', 'name' => 'payment::app.tenant-acl.payment-gateways.destroy'],
        ],
    ],

    'payments' => [
        'name' => 'payment::app.tenant-acl.payments.payments',
        'sort' => 125,
        'permissions' => [
            ['key' => 'payments.show', 'name' => 'payment::app.tenant-acl.payments.show'],
            ['key' => 'payments.capture.confirm', 'name' => 'payment::app.tenant-acl.payments.capture-confirm'],
        ],
    ],

];
