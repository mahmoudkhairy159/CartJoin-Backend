<?php

declare(strict_types=1);

return [
    'name' => 'Subscription',
    'test_adapter_enabled' => env('SUBSCRIPTION_TEST_ADAPTER_ENABLED', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),
    'mail_enabled' => env('SUBSCRIPTION_MAIL_ENABLED', false),
    'dashboard_url' => env('SUBSCRIPTION_DASHBOARD_URL'),
];
