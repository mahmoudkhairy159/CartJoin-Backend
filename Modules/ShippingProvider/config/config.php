<?php

declare(strict_types=1);

return [
    'name' => 'ShippingProvider',
    'test_adapter_enabled' => env('SHIPPING_TEST_ADAPTER_ENABLED', false),
    'dhl' => [
        'enabled' => env('DHL_TRACKING_ENABLED', false),
        'tenants' => env('DHL_TRACKING_TENANTS', ''),
    ],
    'bosta' => [
        'enabled' => env('BOSTA_BOOKINGS_ENABLED', false),
        'test_mode' => env('BOSTA_TEST_MODE', true),
        'tenants' => env('BOSTA_BOOKING_TENANTS', ''),
        'base_url' => env('BOSTA_API_BASE_URL', 'https://app.bosta.co/api/v2'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Carrier driver resolution
    |--------------------------------------------------------------------------
    | The default carrier binding (CarrierInterface::class) resolves to this
    | driver. Per-provider drivers are looked up as "carrier.{code}" named
    | bindings; fall back to the default when no named binding exists.
    */
    'default_driver' => env('SHIPPING_PROVIDER_DEFAULT_DRIVER', 'manual'),

    /*
    |--------------------------------------------------------------------------
    | Webhook ingestion
    |--------------------------------------------------------------------------
    | Idempotency keys (X-Webhook-Id header) are cached for this many seconds
    | to make redelivered carrier webhooks a no-op.
    */
    'webhook_id_ttl' => (int) env('SHIPPING_PROVIDER_WEBHOOK_ID_TTL', 24 * 60 * 60),

    /*
    |--------------------------------------------------------------------------
    | Cache prefix for the webhook idempotency keys.
    */
    'cache_prefix' => env('SHIPPING_PROVIDER_CACHE_PREFIX', 'shippingprovider:'),
];
