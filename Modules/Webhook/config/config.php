<?php

declare(strict_types=1);

return [
    'name' => 'Webhook',
    'queue' => 'webhooks',
    'maintenance_queue' => 'maintenance',
    'connect_timeout_seconds' => 5,
    'timeout_seconds' => 15,
    'disable_after_days' => 3,
    'response_retention_days' => 7,
    'replay_retention_days' => 30,
    'metadata_retention_days' => 90,
];
