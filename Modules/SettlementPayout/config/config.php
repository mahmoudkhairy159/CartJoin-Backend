<?php

declare(strict_types=1);
use Modules\Notification\App\Contracts\NotificationServiceInterface;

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

    'adyen_sandbox' => [
        'enabled' => env('ADYEN_PAYOUT_SANDBOX_ENABLED', false),
        'tenant_id' => env('ADYEN_PAYOUT_SANDBOX_TENANT_ID'),
        'payout_account_id' => env('ADYEN_PAYOUT_SANDBOX_ACCOUNT_ID'),
        'verification_version' => env('ADYEN_PAYOUT_SANDBOX_DESTINATION_VERSION'),
        'source_account' => env('ADYEN_PAYOUT_SANDBOX_BALANCE_ACCOUNT'),
        'transfer_instrument' => env('ADYEN_PAYOUT_SANDBOX_TRANSFER_INSTRUMENT'),
        'api_key' => env('ADYEN_PAYOUT_SANDBOX_API_KEY'),
        'hmac_key' => env('ADYEN_PAYOUT_SANDBOX_HMAC_KEY'),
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
        'notification' => NotificationServiceInterface::class ?? null,
        'audit_log' => null,
        'media_upload' => null,
    ],
];
