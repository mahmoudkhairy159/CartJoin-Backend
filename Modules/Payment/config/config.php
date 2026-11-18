<?php

declare(strict_types=1);

return [
    'name' => 'Payment',
    'orphan_retention_days' => 7,
    'test_adapter_enabled' => env('PAYMENT_TEST_ADAPTER_ENABLED', false),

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
