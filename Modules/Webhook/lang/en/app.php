<?php

declare(strict_types=1);

return [
    'unavailable-error-detail' => 'See the attempt status for details.',
    'response-summary' => 'HTTP :status · :bytes response bytes',
    'created' => 'Webhook created. Save the secret now; it will not be shown again.',
    'updated' => 'Webhook updated.',
    'deleted' => 'Webhook deleted.',
    'blocked' => 'Webhook blocked.',
    'unblocked' => 'Webhook unblocked. It remains inactive until the store activates it.',
    'secret-rotated' => 'Webhook secret rotated. Save it now; it will not be shown again.',
    'test-queued' => 'Test delivery queued.',
    'retry-queued' => 'Delivery replay queued.',
    'not-found' => 'Webhook or delivery not found.',
    'validation-failed' => 'The provided webhook data is invalid.',
    'errors' => [
        'verification-required' => 'Send a successful test to verify this destination before enabling it.',
        'replay-expired' => 'The replay window for this delivery has expired.',
        'rotation-in-progress' => 'A previous signing secret is still active. Revoke it before starting another overlap.',
        'replay-pending' => 'A replay is already queued for this delivery.',
        'replay-unavailable' => 'This delivery is no longer eligible for replay.',
        'unsafe-url' => 'Only public HTTPS webhook URLs without embedded credentials are allowed.',
        'unsafe-port' => 'Webhook URLs must use HTTPS port 443.',
        'unresolved-host' => 'The webhook hostname could not be resolved.',
        'private-address' => 'The webhook hostname resolves to a private or reserved address.',
        'blocked' => 'This webhook is blocked by a platform administrator.',
    ],
    'notifications' => [
        'delivery-exhausted' => 'A webhook delivery exhausted its automatic retries.',
        'disabled' => 'A webhook was disabled after three days of continuous delivery failure.',
    ],
    'delivery-status' => [
        'pending' => 'Pending', 'delivered' => 'Delivered', 'failed' => 'Failed',
        'exhausted' => 'Exhausted', 'cancelled' => 'Cancelled',
    ],
    'attempt-trigger' => ['automatic' => 'Automatic', 'manual' => 'Manual', 'test' => 'Test'],
    'acl' => [
        'diagnostics' => 'View webhook payload diagnostics',
        'webhooks' => 'Webhooks', 'show' => 'View webhooks', 'create' => 'Create webhooks',
        'update' => 'Update webhooks', 'destroy' => 'Delete webhooks', 'test' => 'Test webhooks',
        'deliveries-show' => 'View webhook deliveries', 'deliveries-retry' => 'Retry webhook deliveries',
        'block' => 'Block webhooks', 'unblock' => 'Unblock webhooks',
    ],
];
