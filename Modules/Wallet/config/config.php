<?php

declare(strict_types=1);

return [
    'name' => 'Wallet',

    // How long a checkout hold stays active before expiry sweep.
    'hold_ttl_minutes' => (int) env('WALLET_HOLD_TTL_MINUTES', 30),

    // Maximum rows processed per job chunk to bound long-running work.
    'expiry_batch_size' => (int) env('WALLET_EXPIRY_BATCH_SIZE', 500),
    'reconciliation_batch_size' => (int) env('WALLET_RECONCILIATION_BATCH_SIZE', 500),
    'liability_batch_size' => (int) env('WALLET_LIABILITY_BATCH_SIZE', 500),

    // Pending adjustment expiry (hours) before the reconciliation job sweeps them.
    'adjustment_expiry_hours' => (int) env('WALLET_ADJUSTMENT_EXPIRY_HOURS', 72),

    // Named queues; mirrors the platform queue catalogue.
    'queues' => [
        'expiry' => 'maintenance',
        'reconciliation' => 'maintenance',
        'liability' => 'maintenance',
        'exports' => 'exports',
        'notifications' => 'default',
    ],

    // Platform-admin overview insights aggregate (~10 queries, some over the
    // large ledger table). Mirrors Dashboard's `cache_ttl_seconds`.
    'insights_cache_ttl_seconds' => (int) env('WALLET_INSIGHTS_CACHE_TTL_SECONDS', 300),

    // Export file retention window.
    'export_retention_days' => (int) env('WALLET_EXPORT_RETENTION_DAYS', 7),
    'export_row_limit' => (int) env('WALLET_EXPORT_ROW_LIMIT', 100000),
    'export_disk' => env('WALLET_EXPORT_DISK', 'local'),
];
