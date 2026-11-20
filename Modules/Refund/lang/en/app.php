<?php

declare(strict_types=1);

return [

    'refunds' => [
        'list-retrieved' => 'Refunds retrieved.',
        'retrieved' => 'Refund retrieved.',
        'preview-generated' => 'Refund preview generated.',
        'created' => 'Refund initiated.',
        'settled' => 'Refund settled.',
        'withdrawn' => 'Refund withdrawn.',
        'feature-unavailable' => 'The requested refund method is not available right now.',
        'idempotency-key-required' => 'An idempotency key is required to create a refund.',
    ],

    'refund-status' => [
        'pending' => 'Pending',
        'manual-pending' => 'Manual Pending',
        'succeeded' => 'Succeeded',
        'failed' => 'Failed',
    ],

    'errors' => [
        'not-found' => 'Refund not found.',
    ],

    'acl' => [
        'refunds' => [
            'refunds' => 'Refunds',
            'show' => 'View refunds',
        ],
    ],

    'tenant-acl' => [
        'refunds' => [
            'refunds' => 'Refunds',
            'show' => 'View refunds',
            'create' => 'Create refunds',
            'settle' => 'Settle Refunds',
            'withdraw' => 'Withdraw Manual Refunds',
        ],
    ],

    'vendor-acl' => [
        'refunds' => [
            'refunds' => 'Refunds',
            'show' => 'View refunds',
        ],
    ],

];
