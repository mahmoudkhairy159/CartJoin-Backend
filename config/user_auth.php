<?php

use App\Support\CoreConfigValue;

return [
    'driver' => [
        'phone_login_enabled' => CoreConfigValue::bool('auth_driver_phone_login_enabled', (bool) env('AUTH_DRIVER_PHONE_LOGIN_ENABLED', true)),
        'dual_login_enabled' => CoreConfigValue::bool('auth_driver_dual_login_enabled', (bool) env('AUTH_DRIVER_DUAL_LOGIN_ENABLED', true)),
        'sms_otp_enabled' => CoreConfigValue::bool('auth_driver_sms_otp_enabled', (bool) env('AUTH_DRIVER_SMS_OTP_ENABLED', true)),
        'otp_ttl_minutes' => CoreConfigValue::int('auth_driver_otp_ttl_minutes', (int) env('AUTH_DRIVER_OTP_TTL_MINUTES', 5)),
        'otp_max_attempts' => CoreConfigValue::int('auth_driver_otp_max_attempts', (int) env('AUTH_DRIVER_OTP_MAX_ATTEMPTS', 5)),
        'otp_resend_cooldown_seconds' => CoreConfigValue::int('auth_driver_otp_resend_cooldown_seconds', (int) env('AUTH_DRIVER_OTP_RESEND_COOLDOWN_SECONDS', 60)),
    ],

    'user' => [
        'phone_login_enabled' => CoreConfigValue::bool('auth_user_phone_login_enabled', (bool) env('AUTH_USER_PHONE_LOGIN_ENABLED', true)),
        'dual_login_enabled' => CoreConfigValue::bool('auth_user_dual_login_enabled', (bool) env('AUTH_USER_DUAL_LOGIN_ENABLED', true)),
        'sms_otp_enabled' => CoreConfigValue::bool('auth_user_sms_otp_enabled', (bool) env('AUTH_USER_SMS_OTP_ENABLED', true)),
        'otp_ttl_minutes' => CoreConfigValue::int('auth_user_otp_ttl_minutes', (int) env('AUTH_USER_OTP_TTL_MINUTES', 5)),
        'otp_max_attempts' => CoreConfigValue::int('auth_user_otp_max_attempts', (int) env('AUTH_USER_OTP_MAX_ATTEMPTS', 5)),
        'otp_resend_cooldown_seconds' => CoreConfigValue::int('auth_user_otp_resend_cooldown_seconds', (int) env('AUTH_USER_OTP_RESEND_COOLDOWN_SECONDS', 60)),
    ],
];
