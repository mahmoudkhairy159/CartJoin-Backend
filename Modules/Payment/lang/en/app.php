<?php

declare(strict_types=1);

return [
    'payment-attempt-unresolved' => 'This payment attempt must be resolved before another attempt can start.',
    'payment-terms-frozen' => 'Payment terms cannot be replaced after dispatch. Contact the store to reconcile the existing collection.',
    'apple-pay-unavailable' => 'Apple Pay is unavailable for this store.',
    'missing-gateway-config' => 'Required gateway configuration keys are missing: :keys.',
    'replace-unreadable-gateway-config' => 'Replace the unreadable gateway credentials before enabling this payment method.',
    'gateway-credentials-in-use' => 'Wait for the outstanding payment attempts to finish before replacing these credentials.',
    'gateway-configuration-changed' => 'This payment method changed. Refresh the available methods and try again.',
    'integration-id-invalid' => 'Enter a positive Paymob integration ID.',
    'test' => [
        'unavailable' => 'Payment simulation is unavailable for this payment.',
        'invalid' => 'Choose a valid simulation event and outcome.',
        'conflict' => 'This simulation event already has a different outcome.',
        'finished' => 'This test payment has already finished. Start a new payment attempt if needed.',
        'refund-unavailable' => 'No test refund awaiting confirmation was found for this payment.',
        'refund-finished' => 'This test refund has already finished.',
        'refund-failure-reason' => 'Test adapter reported the refund as failed.',
    ],

    'payment-status' => [
        'pending' => 'Pending',
        'awaiting-confirmation' => 'Awaiting Confirmation',
        'pending-approval' => 'Pending Approval',
        'paid' => 'Paid',
        'failed' => 'Failed',
        'refunded' => 'Refunded',
        'partial-refund' => 'Partial Refund',
        'expired' => 'Expired',
    ],

    'payment-intent-status' => [
        'pending' => 'Pending',
        'processing' => 'Processing',
        'requires-action' => 'Requires Action',
        'succeeded' => 'Succeeded',
        'failed' => 'Failed',
        'cancelled' => 'Cancelled',
    ],

    'gateway-kind' => [
        'online' => 'Online',
        'manual' => 'Manual',
    ],

    'gateway-provider' => [
        'cod' => 'Cash on Delivery',
        'bank-transfer' => 'Bank Transfer',
        'paymob' => 'Paymob',
        'stripe' => 'Stripe',
        'tap' => 'Tap',
        'system-credit' => 'System Credit',
    ],

    'payment-gateways' => [
        'created-successfully' => 'Payment gateway created successfully.',
        'updated-successfully' => 'Payment gateway updated successfully.',
        'deleted-successfully' => 'Payment gateway deleted successfully.',
        'not-found' => 'Payment gateway not found.',
        'provider-already-configured' => 'This provider is already configured for your store.',
        'provider-immutable' => 'The provider field cannot be changed after creation.',
    ],

    'payment-proof' => [
        'unavailable' => 'Payment proof is unavailable.',
        'upload-success' => 'Payment proof uploaded successfully.',
        'proof-required' => 'A proof file is required.',
        'proof-must-be-image' => 'The proof must be an image or PDF file.',
        'proof-invalid-format' => 'The proof must be a file of type: jpg, jpeg, png, webp, pdf.',
        'proof-too-large' => 'The proof may not be larger than 5 MB.',
    ],

    'manual-capture' => [
        'approved' => 'Manual capture approved.',
        'rejected' => 'Manual capture rejected.',
        'approve-unavailable' => 'This payment cannot be approved in its current state. Refresh the list and review the payment.',
        'reject-unavailable' => 'This payment cannot be rejected in its current state. Refresh the list and review the payment.',
        'reason-required' => 'A rejection reason is required.',
        'reason-too-long' => 'The rejection reason may not be longer than 1000 characters.',
    ],

    'notifications' => [
        'proof-rejected-title' => 'Payment proof rejected',
        'proof-rejected-message' => 'Your payment proof for order :order was rejected: :reason. Please upload a new proof to continue.',
        'proof-rejected-invoice-message' => 'Your payment proof for invoice :invoice was rejected: :reason. Please upload a new proof to continue.',
    ],

    'payment' => [
        'initiated' => 'Payment initiated.',
        'invalid-gateway' => 'The selected payment method is not supported.',
        'gateway-unavailable' => 'The selected payment method is not available for this store.',
        'no-gateway-configured' => 'No payment method is available for this store.',
    ],

    'webhook' => [
        'received' => 'Webhook received.',
        'empty-payload' => 'Webhook payload is empty.',
        'rejected' => 'Webhook rejected.',
        'replay-dispatched' => 'The stored event matched a payment and was queued for processing.',
        'replay-unmatched' => 'The stored event does not resolve to a payment yet.',
    ],

    'tenant-acl' => [
        'payment-gateways' => [
            'payment-gateways' => 'Payment Gateways',
            'show' => 'View payment gateways',
            'create' => 'Create payment gateways',
            'update' => 'Update payment gateways',
            'destroy' => 'Delete payment gateways',
        ],
        'payments' => [
            'payments' => 'Payments',
            'show' => 'View payments',
            'capture-confirm' => 'Confirm Manual Capture',
        ],
    ],

    'acl' => [
        'payments' => [
            'payments' => 'Payments',
            'transactions-show' => 'View payment transactions',
            'gateways-manage' => 'Manage payment gateways',
            'export' => 'Export payments',
        ],
    ],

];
