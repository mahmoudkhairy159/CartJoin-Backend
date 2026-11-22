<?php

declare(strict_types=1);

use Modules\Core\App\Models\CoreConfig;

$notificationRetentionLimit = 3650;

return [
    'title_en' => [
        'key' => 'title_en',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_GENERAL,
        'display_name' => 'Title (English)',
    ],
    'title_ar' => [
        'key' => 'title_ar',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_GENERAL,
        'display_name' => 'Title (Arabic)',
    ],
    'slogan_en' => [
        'key' => 'slogan_en',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_GENERAL,
        'display_name' => 'Slogan (English)',
    ],
    'slogan_ar' => [
        'key' => 'slogan_ar',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_GENERAL,
        'display_name' => 'Slogan (Arabic)',
    ],
    'summary_en' => [
        'key' => 'summary_en',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_GENERAL,
        'display_name' => 'Summary (English)',
    ],
    'summary_ar' => [
        'key' => 'summary_ar',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_GENERAL,
        'display_name' => 'Summary (Arabic)',
    ],

    'auth_user_phone_login_enabled' => [
        'key' => 'auth_user_phone_login_enabled',
        'type' => CoreConfig::TYPE_BOOLEAN,
        'value' => '1',
        'fallback_config' => 'user_auth.user.phone_login_enabled',
        'validation' => ['required', 'in:1,0'],
        'section' => CoreConfig::SECTION_TYPE_GENERAL,
        'display_name' => 'Auth (User) — Phone login enabled',
    ],
    'auth_user_dual_login_enabled' => [
        'key' => 'auth_user_dual_login_enabled',
        'type' => CoreConfig::TYPE_BOOLEAN,
        'value' => '1',
        'fallback_config' => 'user_auth.user.dual_login_enabled',
        'validation' => ['required', 'in:1,0'],
        'section' => CoreConfig::SECTION_TYPE_GENERAL,
        'display_name' => 'Auth (User) — Dual login enabled',
    ],
    'auth_user_sms_otp_enabled' => [
        'key' => 'auth_user_sms_otp_enabled',
        'type' => CoreConfig::TYPE_BOOLEAN,
        'value' => '1',
        'fallback_config' => 'user_auth.user.sms_otp_enabled',
        'validation' => ['required', 'in:1,0'],
        'section' => CoreConfig::SECTION_TYPE_GENERAL,
        'display_name' => 'Auth (User) — SMS OTP enabled',
    ],
    'auth_user_otp_ttl_minutes' => [
        'key' => 'auth_user_otp_ttl_minutes',
        'type' => CoreConfig::TYPE_NUMBER,
        'value' => '5',
        'fallback_config' => 'user_auth.user.otp_ttl_minutes',
        'validation' => ['required', 'integer', 'min:1', 'max:15'],
        'section' => CoreConfig::SECTION_TYPE_GENERAL,
        'display_name' => 'Auth (User) — OTP TTL (minutes)',
    ],
    'auth_user_otp_max_attempts' => [
        'key' => 'auth_user_otp_max_attempts',
        'type' => CoreConfig::TYPE_NUMBER,
        'value' => '5',
        'fallback_config' => 'user_auth.user.otp_max_attempts',
        'validation' => ['required', 'integer', 'min:1', 'max:10'],
        'section' => CoreConfig::SECTION_TYPE_GENERAL,
        'display_name' => 'Auth (User) — OTP max attempts',
    ],
    'auth_user_otp_resend_cooldown_seconds' => [
        'key' => 'auth_user_otp_resend_cooldown_seconds',
        'type' => CoreConfig::TYPE_NUMBER,
        'value' => '60',
        'fallback_config' => 'user_auth.user.otp_resend_cooldown_seconds',
        'validation' => ['required', 'integer', 'min:0', 'max:86400'],
        'section' => CoreConfig::SECTION_TYPE_GENERAL,
        'display_name' => 'Auth (User) — OTP resend cooldown (seconds)',
    ],

    // -----------------------------
    // Client Mobile App Settings
    // All settings used by the client/end-user application
    // -----------------------------
    'mobile_app_client_google_store_link' => [
        'key' => 'mobile_app_client_google_store_link',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'url:http,https'],
        'section' => CoreConfig::SECTION_TYPE_CLIENT_MOBILE,
        'display_name' => 'Client App Google Play Link',
    ],
    'mobile_app_client_apple_store_link' => [
        'key' => 'mobile_app_client_apple_store_link',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'url:http,https'],
        'section' => CoreConfig::SECTION_TYPE_CLIENT_MOBILE,
        'display_name' => 'Client App Apple App Store Link',
    ],
    'mobile_app_client_android_version' => [
        'key' => 'mobile_app_client_android_version',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]+(?:\.[0-9]+){0,2}$/D'],
        'section' => CoreConfig::SECTION_TYPE_CLIENT_MOBILE,
        'display_name' => 'Client App Android Version',
    ],
    'mobile_app_client_ios_version' => [
        'key' => 'mobile_app_client_ios_version',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]+(?:\.[0-9]+){0,2}$/D'],
        'section' => CoreConfig::SECTION_TYPE_CLIENT_MOBILE,
        'display_name' => 'Client App iOS Version',
    ],
    'mobile_app_client_android_minimum_version' => [
        'key' => 'mobile_app_client_android_minimum_version',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]+(?:\.[0-9]+){0,2}$/D'],
        'section' => CoreConfig::SECTION_TYPE_CLIENT_MOBILE,
        'display_name' => 'Client App Android Minimum Version',
    ],
    'mobile_app_client_ios_minimum_version' => [
        'key' => 'mobile_app_client_ios_minimum_version',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]+(?:\.[0-9]+){0,2}$/D'],
        'section' => CoreConfig::SECTION_TYPE_CLIENT_MOBILE,
        'display_name' => 'Client App iOS Minimum Version',
    ],

    'privacy_policy_en' => [
        'key' => 'privacy_policy_en',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_TERMS,
        'display_name' => 'Privacy Policy (English)',
    ],
    'privacy_policy_ar' => [
        'key' => 'privacy_policy_ar',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_TERMS,
        'display_name' => 'Privacy Policy (Arabic)',
    ],
    'cancellation_policy_en' => [
        'key' => 'cancellation_policy_en',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_TERMS,
        'display_name' => 'Cancellation Policy (English)',
    ],

    'cancellation_policy_ar' => [
        'key' => 'cancellation_policy_ar',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_TERMS,
        'display_name' => 'Cancellation Policy (Arabic)',
    ],
    'terms_of_services_en' => [
        'key' => 'terms_of_services_en',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_TERMS,
        'display_name' => 'Terms of Services (English)',
    ],
    'terms_of_services_ar' => [
        'key' => 'terms_of_services_ar',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_TERMS,
        'display_name' => 'Terms of Services (Arabic)',
    ],

    // -----------------------------
    // Client App Terms & Policies
    // -----------------------------
    'privacy_policy_client_en' => [
        'key' => 'privacy_policy_client_en',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_CLIENT_TERMS,
        'display_name' => 'Client Privacy Policy (English)',
    ],
    'privacy_policy_client_ar' => [
        'key' => 'privacy_policy_client_ar',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_CLIENT_TERMS,
        'display_name' => 'Client Privacy Policy (Arabic)',
    ],
    'cancellation_policy_client_en' => [
        'key' => 'cancellation_policy_client_en',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_CLIENT_TERMS,
        'display_name' => 'Client Cancellation Policy (English)',
    ],
    'cancellation_policy_client_ar' => [
        'key' => 'cancellation_policy_client_ar',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_CLIENT_TERMS,
        'display_name' => 'Client Cancellation Policy (Arabic)',
    ],
    'terms_of_services_client_en' => [
        'key' => 'terms_of_services_client_en',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_CLIENT_TERMS,
        'display_name' => 'Client Terms of Services (English)',
    ],
    'terms_of_services_client_ar' => [
        'key' => 'terms_of_services_client_ar',
        'type' => CoreConfig::TYPE_STRING,
        'value' => '',
        'validation' => ['nullable', 'string'],
        'section' => CoreConfig::SECTION_TYPE_CLIENT_TERMS,
        'display_name' => 'Client Terms of Services (Arabic)',
    ],

    // -----------------------------
    // General Settings
    // -----------------------------
    'auto_delete_notifications' => [
        'key' => 'auto_delete_notifications',
        'type' => CoreConfig::TYPE_BOOLEAN,
        'value' => '0',
        'validation' => ['nullable', 'in:1,0'],
        'section' => CoreConfig::SECTION_TYPE_GENERAL,
        'display_name' => 'Notification pruning – Enable/Disable',
    ],

    'auto_delete_notifications_days' => [
        'key' => 'auto_delete_notifications_days',
        'type' => CoreConfig::TYPE_NUMBER,
        'value' => '90',
        'validation' => ['required', 'integer', 'min:1', 'max:'.$notificationRetentionLimit],
        'stored_upper_bound' => $notificationRetentionLimit,
        'section' => CoreConfig::SECTION_TYPE_GENERAL,
        'display_name' => 'Notification pruning – After (days)',
    ],

];
