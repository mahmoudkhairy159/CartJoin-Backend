<?php

declare(strict_types=1);

return [
    'name' => 'Webhook',
    'queue' => 'default',
    'maintenance_queue' => 'maintenance',
    'connect_timeout_seconds' => 5,
    'timeout_seconds' => 15,
    'response_body_limit' => 8192,
    'retry_delays_seconds' => [60, 300, 1800, 7200, 43200],
    'max_automatic_attempts' => 6,
    'disable_after_days' => 3,
];
