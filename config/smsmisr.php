<?php

declare(strict_types=1);

return [
    'base_url' => env('SMSMISR_BASE_URL', 'https://smsmisr.com'),
    'environment' => env('SMSMISR_ENVIRONMENT', 1),
    'username' => env('SMSMISR_USERNAME'),
    'password' => env('SMSMISR_PASSWORD'),
    'sender' => env('SMSMISR_SENDER'),
    'otp_template' => env('SMSMISR_OTP_TEMPLATE'),
    'language' => env('SMSMISR_LANGUAGE', 1),
    'timeout_seconds' => (int) env('SMSMISR_TIMEOUT_SECONDS', 10),
    'retry_times' => (int) env('SMSMISR_RETRY_TIMES', 2),
];
