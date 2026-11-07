<?php

declare(strict_types=1);

return [
    'user' => [
        'phone_login_enabled' => (bool) env('AUTH_USER_PHONE_LOGIN_ENABLED', true),
        'dual_login_enabled' => (bool) env('AUTH_USER_DUAL_LOGIN_ENABLED', true),
        'sms_otp_enabled' => (bool) env('AUTH_USER_SMS_OTP_ENABLED', true),
        'otp_ttl_minutes' => (int) env('AUTH_USER_OTP_TTL_MINUTES', 5),
        'otp_max_attempts' => (int) env('AUTH_USER_OTP_MAX_ATTEMPTS', 5),
        'otp_resend_cooldown_seconds' => (int) env('AUTH_USER_OTP_RESEND_COOLDOWN_SECONDS', 60),
    ],
];
