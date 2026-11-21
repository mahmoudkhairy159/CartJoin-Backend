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
    | Online attempt TTL (BE-3)
    |--------------------------------------------------------------------------
    |
    | When a hosted/online intent is published, payment_intents.expires_at is
    | set to now + this many minutes. ExpireStalePaymentsJob (every 5 minutes,
    | per tenant) inquires the provider for every PENDING payment whose intent
    | has lapsed: paid → processed like a webhook; definitely not paid →
    | EXPIRED, the intent is cancelled and the stock/wallet/gift-card/loyalty
    | holds are released while the invoice stays payable for a new attempt.
    |
    */
    'online_attempt_ttl_minutes' => env('PAYMENT_ONLINE_ATTEMPT_TTL_MINUTES', 60),

    /*
    |--------------------------------------------------------------------------
    | Decline retry window (BE-3)
    |--------------------------------------------------------------------------
    |
    | The first declined/failed webhook marks the payment FAILED but no longer
    | cancels the orders or the invoice. The buyer may retry with any allowed
    | method until this window (measured from the first failure) lapses; only
    | then does PaymentDeclineRecovery cancel the orders and the draft
    | invoice through its scheduled sweep.
    |
    */
    'decline_retry_window_hours' => env('PAYMENT_DECLINE_RETRY_WINDOW_HOURS', 24),

    /*
    |--------------------------------------------------------------------------
    | Expiry inquiry attempt cap (BE-3, BE-1 pattern)
    |--------------------------------------------------------------------------
    |
    | When the expiry sweeper's inquiry keeps coming back "unknown" the
    | payment is left untouched and retried on the next tick. Attempts are
    | counted on payments.inquiry_attempts; at this cap the payment stops
    | being retried automatically and a hosted_attempt_unknown reconciliation
    | case is opened as its dead letter.
    |
    */
    'expiry_inquiry_max_attempts' => env('PAYMENT_EXPIRY_INQUIRY_MAX_ATTEMPTS', 10),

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
