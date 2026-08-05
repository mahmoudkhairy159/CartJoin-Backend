<?php

return [
    'name' => 'GiftCard',
    'code_digest_key' => env('GIFT_CARD_CODE_DIGEST_KEY', env('APP_KEY')),
    'reservation_ttl_minutes' => 30,
    'proof_attempts_per_minute' => 10,
    'queues' => ['delivery' => 'critical', 'exports' => 'exports', 'maintenance' => 'maintenance'],
];
