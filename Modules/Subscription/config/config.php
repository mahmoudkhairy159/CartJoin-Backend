<?php

declare(strict_types=1);

return [
    'name' => 'Subscription',
    'merchant_lifecycle_source_is_test' => false,
    'test_adapter_enabled' => env('SUBSCRIPTION_TEST_ADAPTER_ENABLED', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),
    'mail_enabled' => env('SUBSCRIPTION_MAIL_ENABLED', false),
    'dashboard_url' => env('SUBSCRIPTION_DASHBOARD_URL'),
    'paymob' => [
        'enabled' => env('SUBSCRIPTION_PAYMOB_ENABLED', false),
        'public_key' => env('SUBSCRIPTION_PAYMOB_PUBLIC_KEY'),
        'secret_key' => env('SUBSCRIPTION_PAYMOB_SECRET_KEY'),
        'api_key' => env('SUBSCRIPTION_PAYMOB_API_KEY'),
        'hmac_secret' => env('SUBSCRIPTION_PAYMOB_HMAC_SECRET'),
        'integration_id' => env('SUBSCRIPTION_PAYMOB_INTEGRATION_ID'),
    ],
];
