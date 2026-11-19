<?php

declare(strict_types=1);

use Modules\Admin\App\Models\Admin;
use Modules\Notification\App\Services\Drivers\DatabaseDriver;
use Modules\Notification\App\Services\Drivers\EmailDriver;
use Modules\Notification\App\Services\Drivers\FcmDriver;
use Modules\Notification\App\Services\Drivers\SmsDriver;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\VendorAdmin\App\Models\VendorAdmin;

return [
    'name' => 'Notification',
    'review_reminder_test_enabled' => env('NOTIFICATION_REVIEW_REMINDER_TEST_ENABLED', false),
    'marketing_test_enabled' => env('NOTIFICATION_MARKETING_TEST_ENABLED', false),
    'test_sms_enabled' => env('NOTIFICATION_TEST_SMS_ENABLED', env('APP_ENV') === 'local'),
    'user_model' => User::class,

    /*
    |--------------------------------------------------------------------------
    | User Type Mappings
    |--------------------------------------------------------------------------
    |
    | Map user type keys to their corresponding model classes.
    | This is used when sending notifications to specific user types.
    |
    */
    'user_types' => [
        'user' => User::class,
        'admin' => Admin::class,
        'tenant_admin' => TenantAdmin::class,
        'vendor_admin' => VendorAdmin::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Notification Drivers
    |--------------------------------------------------------------------------
    |
    | Map notification channels to their driver classes.
    |
    */
    'drivers' => [
        'database' => DatabaseDriver::class,
        'email' => EmailDriver::class,
        'sms' => SmsDriver::class,
        'fcm' => FcmDriver::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue Configuration
    |--------------------------------------------------------------------------
    |
    | Configure queue names for notifications. You can use priority-based
    | queues or channel-based queues for better organization.
    |
    */
    // 'queue' => env('NOTIFICATION_QUEUE', 'notifications'),
    'queue' => env('NOTIFICATION_QUEUE', 'default'),

    /*
    |--------------------------------------------------------------------------
    | Channel-based Queues
    |--------------------------------------------------------------------------
    |
    | Map specific channels to dedicated queues for better load distribution.
    |
    */
    'channel_queues' => [
        'fcm' => env('NOTIFICATION_FCM_QUEUE', 'notifications-fcm'),
        'email' => env('NOTIFICATION_EMAIL_QUEUE', 'notifications-email'),
        'sms' => env('NOTIFICATION_SMS_QUEUE', 'notifications-sms'),
        'database' => env('NOTIFICATION_DATABASE_QUEUE', 'notifications-database'),
        // 'fcm' => env('NOTIFICATION_FCM_QUEUE', 'default'),
        // 'email' => env('NOTIFICATION_EMAIL_QUEUE', 'default'),
        // 'sms' => env('NOTIFICATION_SMS_QUEUE', 'default'),
        // 'database' => env('NOTIFICATION_DATABASE_QUEUE', 'default'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting
    |--------------------------------------------------------------------------
    |
    | Configure rate limits per channel to prevent overwhelming external services.
    | Format: 'channel' => max_attempts per time window
    |
    */
    'rate_limits' => [
        'fcm' => env('NOTIFICATION_FCM_RATE_LIMIT', 100), // per minute
        'email' => env('NOTIFICATION_EMAIL_RATE_LIMIT', 60), // per minute
        'sms' => env('NOTIFICATION_SMS_RATE_LIMIT', 30), // per minute
        'database' => env('NOTIFICATION_DATABASE_RATE_LIMIT', 1000), // per minute
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limit Decay
    |--------------------------------------------------------------------------
    |
    | Time window in minutes for rate limiting per channel.
    |
    */
    'rate_limit_decay' => [
        'fcm' => env('NOTIFICATION_FCM_RATE_DECAY', 1), // minutes
        'email' => env('NOTIFICATION_EMAIL_RATE_DECAY', 1), // minutes
        'sms' => env('NOTIFICATION_SMS_RATE_DECAY', 1), // minutes
        'database' => env('NOTIFICATION_DATABASE_RATE_DECAY', 1), // minutes
    ],

    /*
    |--------------------------------------------------------------------------
    | Circuit Breaker Configuration
    |--------------------------------------------------------------------------
    |
    | Circuit breaker prevents sending notifications when a service is failing.
    | Opens after threshold failures, closes after timeout.
    |
    */
    'circuit_breaker_threshold' => [
        'fcm' => env('NOTIFICATION_FCM_CIRCUIT_BREAKER_THRESHOLD', 10),
        'email' => env('NOTIFICATION_EMAIL_CIRCUIT_BREAKER_THRESHOLD', 10),
        'sms' => env('NOTIFICATION_SMS_CIRCUIT_BREAKER_THRESHOLD', 10),
        'database' => env('NOTIFICATION_DATABASE_CIRCUIT_BREAKER_THRESHOLD', 50),
    ],

    'circuit_breaker_timeout' => [
        'fcm' => env('NOTIFICATION_FCM_CIRCUIT_BREAKER_TIMEOUT', 300), // seconds (5 minutes)
        'email' => env('NOTIFICATION_EMAIL_CIRCUIT_BREAKER_TIMEOUT', 300),
        'sms' => env('NOTIFICATION_SMS_CIRCUIT_BREAKER_TIMEOUT', 300),
        'database' => env('NOTIFICATION_DATABASE_CIRCUIT_BREAKER_TIMEOUT', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Metrics Tracking
    |--------------------------------------------------------------------------
    |
    | Enable/disable metrics tracking for monitoring and analytics.
    |
    */
    'track_metrics' => env('NOTIFICATION_TRACK_METRICS', true),
];
