<?php

declare(strict_types=1);

return [

    'refunds' => [
        'list-retrieved' => 'Refunds retrieved.',
        'retrieved' => 'Refund retrieved.',
        'preview-generated' => 'Refund preview generated.',
        'created' => 'Refund initiated.',
        'settled' => 'Refund settled.',
        'verified' => 'Refund verification completed.',
        'withdrawn' => 'Refund withdrawn.',
        'feature-unavailable' => 'The requested refund method is not available right now.',
        'idempotency-key-required' => 'An idempotency key is required to create a refund.',
        'gateway-unavailable' => 'The payment gateway for provider ":provider" is not configured, so this refund cannot be executed.',
        'self-settle-forbidden' => 'You cannot settle a refund you initiated unless you hold the self-settle permission.',
        'settlement-reference-required' => 'A settlement reference is required to settle a refund manually.',
        'proof-invalid-format' => 'The settlement proof must be a PDF, JPG or PNG file.',
        'proof-too-large' => 'The settlement proof must not exceed 5 MB.',
        'proof-storage-failed' => 'The settlement proof could not be stored.',
        'verify-not-pending' => 'Only a pending refund can be verified.',
        'verify-not-online' => 'Only online gateway refunds can be verified against the provider.',
        'verify-too-soon' => 'A refund can be verified two minutes after it was dispatched.',
        'ceiling-exceeded' => 'The refunds recorded on this payment would exceed the captured amount; the operation was refused for review.',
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
            'self-settle' => 'Settle Own Initiated Refunds',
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
