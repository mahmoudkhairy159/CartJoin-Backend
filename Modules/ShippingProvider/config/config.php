<?php

declare(strict_types=1);

return [
    'name' => 'ShippingProvider',
    'test_adapter_enabled' => env('SHIPPING_TEST_ADAPTER_ENABLED', false),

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
