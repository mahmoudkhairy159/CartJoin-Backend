<?php

declare(strict_types=1);

return [
    'name' => 'Payment',
    'orphan_retention_days' => 7,
    'test_adapter_enabled' => env('PAYMENT_TEST_ADAPTER_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Webhook sweeper retry cap
    |--------------------------------------------------------------------------
    |
    | RetryFailedPaymentWebhooksJob re-dispatches recorded-but-unprocessed
    | webhook events. Without a cap a deterministic failure (e.g. a unique
    | constraint violation in the transition) was retried forever, every
    | five minutes (BE-1). Attempts are counted on payment_events.retry_
    | attempts with exponential backoff on payment_events.last_retry_at;
    | once the cap is reached the event stops being re-dispatched and a
    | payment_event_review reconciliation case is opened as its dead letter.
    |
    */
    'webhook_retry_max_attempts' => env('PAYMENT_WEBHOOK_RETRY_MAX_ATTEMPTS', 10),

    /*
    |--------------------------------------------------------------------------
    | Payment proof storage disk
    |--------------------------------------------------------------------------
    |
    | Bank-transfer proofs contain personal financial detail and must land on
    | a non-public disk. The default `local` disk is rooted at
    | storage/app/private and serves no public URL.
    |
    | Gateway credentials are NOT configured here — they are per tenant, held
    | encrypted in payment_gateways.config.
    |
    */
    'proof_disk' => env('PAYMENT_PROOF_DISK', 'local'),
];
