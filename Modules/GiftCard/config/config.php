<?php

declare(strict_types=1);

return [
    'name' => 'GiftCard',
    'code_digest_key' => env('GIFT_CARD_CODE_DIGEST_KEY', env('APP_KEY')),

    // Fallback reservation TTL. A tenant gift-card policy overrides this per tenant.
    'reservation_ttl_minutes' => 30,
    'proof_attempts_per_minute' => 10,

    // How long the encrypted, single-use raw code stays available for delivery.
    // Must outlive a pending purchase waiting on payment capture; the entry is
    // pulled (not read) by DeliverGiftCardJob, so it never survives delivery.
    'delivery_secret_ttl_hours' => 720,

    'queues' => ['delivery' => 'critical', 'exports' => 'exports', 'maintenance' => 'maintenance'],
];
