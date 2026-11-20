<?php

declare(strict_types=1);

return [
    'name' => 'Loyalty',

    // How long a cart redemption reservation stays active before expiry sweep.
    'reservation_ttl_minutes' => (int) env('LOYALTY_RESERVATION_TTL_MINUTES', 30),

    // Default lead times (days) for the upcoming-expiry reminder buckets.
    'reminder_offset_days' => array_map('intval', array_filter(explode(',', (string) env('LOYALTY_REMINDER_OFFSET_DAYS', '7,30,60')))) ?: [7, 30, 60],

    // Maximum rows processed per job chunk to bound long-running work.
    'expiry_batch_size' => (int) env('LOYALTY_EXPIRY_BATCH_SIZE', 500),
    'reconciliation_batch_size' => (int) env('LOYALTY_RECONCILIATION_BATCH_SIZE', 500),
    'tier_recalculation_batch_size' => (int) env('LOYALTY_TIER_BATCH_SIZE', 500),

    'order_reward_recovery_days' => (int) env('LOYALTY_ORDER_REWARD_RECOVERY_DAYS', 2),

    // Signed-integer negative floor applied when refund clawback exceeds balance.
    'negative_floor_default' => (int) env('LOYALTY_NEGATIVE_FLOOR_DEFAULT', 0),

    // Rate-limit throttles (defined in RouteServiceProvider::boot()).
    'rate_limits' => [
        'preview_per_minute' => (int) env('LOYALTY_PREVIEW_PER_MINUTE', 30),
        'apply_per_minute' => (int) env('LOYALTY_APPLY_PER_MINUTE', 10),
    ],

    'risk' => [
        'earning_points_24h' => (int) env('LOYALTY_RISK_EARNING_POINTS_24H', 5000),
        'refunded_awards_30d' => (int) env('LOYALTY_RISK_REFUNDED_AWARDS_30D', 3),
        'manual_adjustment_points' => (int) env('LOYALTY_RISK_MANUAL_ADJUSTMENT_POINTS', 1000),
    ],

    // Named queues; mirrors the platform queue catalogue.
    'queues' => [
        'expiry' => 'maintenance',
        'reminders' => 'default',
        'tiers' => 'default',
        'reconciliation' => 'maintenance',
        'exports' => 'exports',
        'notifications' => 'default',
    ],

    // Export file retention window.
    'export_retention_days' => (int) env('LOYALTY_EXPORT_RETENTION_DAYS', 7),
    'export_row_limit' => (int) env('LOYALTY_EXPORT_ROW_LIMIT', 100000),
];
