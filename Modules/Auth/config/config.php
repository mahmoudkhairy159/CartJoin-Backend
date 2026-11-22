<?php

declare(strict_types=1);

return [
    'name' => 'Auth',
    'customer_google_link_enabled' => env('AUTH_CUSTOMER_GOOGLE_LINK_ENABLED', false),
    'test_customer_email_enabled' => env('AUTH_TEST_CUSTOMER_EMAIL_ENABLED', false),
    'customer_verification_live_sms' => env('AUTH_CUSTOMER_VERIFICATION_LIVE_SMS', false),
    'customer_verification_smtp_mailer' => env('AUTH_CUSTOMER_VERIFICATION_SMTP_MAILER'),
];
