<?php

declare(strict_types=1);

return [
    'name' => 'Subscription',
    'merchant_lifecycle_source_is_test' => false,
    'test_adapter_enabled' => env('SUBSCRIPTION_TEST_ADAPTER_ENABLED', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),
    'mail_enabled' => env('SUBSCRIPTION_MAIL_ENABLED', false),
    'automatic_renewal' => [
        'enabled' => (bool) env('SUBSCRIPTION_AUTO_RENEWAL_ENABLED', false),
        'integration_id' => (int) env('SUBSCRIPTION_PAYMOB_MIT_INTEGRATION_ID', 0),
    ],
    'capacity_packs_enabled' => (bool) env('SUBSCRIPTION_CAPACITY_PACKS_ENABLED', false),
    'application_email_enabled' => (bool) env('SUBSCRIPTION_APPLICATION_EMAIL_ENABLED', false),
    'documents' => [
        'retention_days' => (int) env('MERCHANT_APPLICATION_DOCUMENT_RETENTION_DAYS', 0),
        'types' => [
            'store' => array_values(array_filter(explode(',', (string) env('MERCHANT_STORE_DOCUMENT_TYPES', '')))),
            'marketplace' => array_values(array_filter(explode(',', (string) env('MERCHANT_MARKETPLACE_DOCUMENT_TYPES', '')))),
        ],
    ],
    'tax' => [
        'version' => env('SUBSCRIPTION_TAX_POLICY_VERSION'),
        'mode' => env('SUBSCRIPTION_TAX_MODE'),
        'rate' => env('SUBSCRIPTION_TAX_RATE'),
    ],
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
