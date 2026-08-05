<?php

declare(strict_types=1);

return [
    'name' => 'SettlementPayout',

    /*
    |--------------------------------------------------------------------------
    | Money scale
    |--------------------------------------------------------------------------
    | bcmath scale for stored money — matches every finance column (decimal(12,2)).
    */
    'rounding' => [
        'scale' => 2,
    ],

    /*
    |--------------------------------------------------------------------------
    | Generation defaults
    |--------------------------------------------------------------------------
    */
    'generation' => [
        // Minutes a `generating` statement may remain before being treated as
        // abandoned (housekeeping / reconciliation; not an automatic failure).
        'generating_timeout_minutes' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Manual payout
    |--------------------------------------------------------------------------
    */
    'payout' => [
        // Hours after which a `processing` payout is surfaced as stale for
        // reconciliation. Never auto-failed (REQ-058-018).
        'stale_processing_hours' => 72,
    ],

    /*
    |--------------------------------------------------------------------------
    | Reference number prefixes
    |--------------------------------------------------------------------------
    */
    'numbers' => [
        'settlement_prefix' => 'STL-',
        'payout_prefix' => 'PAY-',
    ],

    /*
    |--------------------------------------------------------------------------
    | Optional integrations
    |--------------------------------------------------------------------------
    | Resolved lazily; core writes succeed when these are unbound.
    */
    'integrations' => [
        'notification' => \Modules\Notification\App\Contracts\NotificationServiceInterface::class ?? null,
        'audit_log' => null,
        'media_upload' => null,
    ],
];
