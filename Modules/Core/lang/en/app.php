<?php

declare(strict_types=1);

return [
    'import-templates' => [
        'import-templates' => 'Import Templates',
        'show' => 'View Import Templates',
        'not-found' => 'Import template not found.',
        'file-missing' => 'Import template file is missing on the server.',
    ],
    'configs' => [
        'configs' => 'Configs',
        'show' => 'Show Configs',
        'update' => 'update a Config',
        'updated-successfully' => 'Config updated successfully',
        'updated-failed' => 'Config updated failed',
        'unknown-key' => 'The config key ":key" is not registered.',

        // Per-key display names for the config registry (reference-data
        // configs tab). The repository resolves these at request time from
        // the Accept-Language locale; the English registry string is the
        // fallback for keys that miss here.
        'entries' => [
            'title_en' => 'Title (English)',
            'title_ar' => 'Title (Arabic)',
            'slogan_en' => 'Slogan (English)',
            'slogan_ar' => 'Slogan (Arabic)',
            'summary_en' => 'Summary (English)',
            'summary_ar' => 'Summary (Arabic)',
            'auth_user_phone_login_enabled' => 'Auth (User) — Phone login enabled',
            'auth_user_dual_login_enabled' => 'Auth (User) — Dual login enabled',
            'auth_user_sms_otp_enabled' => 'Auth (User) — SMS OTP enabled',
            'auth_user_otp_ttl_minutes' => 'Auth (User) — OTP TTL (minutes)',
            'auth_user_otp_max_attempts' => 'Auth (User) — OTP max attempts',
            'auth_user_otp_resend_cooldown_seconds' => 'Auth (User) — OTP resend cooldown (seconds)',
            'mobile_app_client_google_store_link' => 'Client App Google Play Link',
            'mobile_app_client_apple_store_link' => 'Client App Apple App Store Link',
            'mobile_app_client_android_version' => 'Client App Android Version',
            'mobile_app_client_ios_version' => 'Client App iOS Version',
            'mobile_app_client_android_minimum_version' => 'Client App Android Minimum Version',
            'mobile_app_client_ios_minimum_version' => 'Client App iOS Minimum Version',
            'privacy_policy_en' => 'Privacy Policy (English)',
            'privacy_policy_ar' => 'Privacy Policy (Arabic)',
            'cancellation_policy_en' => 'Cancellation Policy (English)',
            'cancellation_policy_ar' => 'Cancellation Policy (Arabic)',
            'terms_of_services_en' => 'Terms of Services (English)',
            'terms_of_services_ar' => 'Terms of Services (Arabic)',
            'privacy_policy_client_en' => 'Client Privacy Policy (English)',
            'privacy_policy_client_ar' => 'Client Privacy Policy (Arabic)',
            'cancellation_policy_client_en' => 'Client Cancellation Policy (English)',
            'cancellation_policy_client_ar' => 'Client Cancellation Policy (Arabic)',
            'terms_of_services_client_en' => 'Client Terms of Services (English)',
            'terms_of_services_client_ar' => 'Client Terms of Services (Arabic)',
            'auto_delete_notifications' => 'Notification pruning – Enable/Disable',
            'auto_delete_notifications_days' => 'Notification pruning – After (days)',
        ],
    ],
    'tags' => [
        'tags' => 'Tags',
        'show' => 'Show Tags',
        'create' => 'create a Tag',
        'update' => 'update a Tag',
        'destroy' => 'delete a Tag',
        'created-successfully' => 'Tag created successfully',
        'updated-successfully' => 'Tag updated successfully',
        'deleted-successfully' => 'Tag deleted successfully',
        'created-failed' => 'Tag created failed',
        'updated-failed' => 'Tag updated failed',
        'deleted-failed' => 'Tag deleted failed',
    ],

    'weekdays' => [
        'sunday' => 'Sunday',
        'monday' => 'Monday',
        'tuesday' => 'Tuesday',
        'wednesday' => 'Wednesday',
        'thursday' => 'Thursday',
        'friday' => 'Friday',
        'saturday' => 'Saturday',
    ],

    'colors' => [
        'colors' => 'Colors',
        'show' => 'Show Colors',
        'create' => 'Create New Color',
        'update' => 'Update Color',
        'destroy' => 'Permanently Delete Color',
        'created-successfully' => 'Color created successfully',
        'updated-successfully' => 'Color updated successfully',
        'deleted-successfully' => 'Color deleted successfully',
        'created-failed' => 'Failed to create color',
        'updated-failed' => 'Failed to update color',
        'deleted-failed' => 'Failed to delete color',
    ],

    'uploads' => [
        'uploads' => 'Uploads',
        'generate' => 'Generate Presigned Upload URL',
    ],

    'vendor-acl' => [
        'colors' => [
            'label' => 'Vendor Colors',
            'show' => 'View Colors',
        ],
        'tags' => [
            'label' => 'Vendor Tags',
            'show' => 'View Tags',
        ],
        'configs' => [
            'label' => 'Vendor Configs',
            'show' => 'View Storefront Configs',
        ],
        'uploads' => [
            'label' => 'Vendor Uploads',
            'generate' => 'Generate Presigned Upload URL',
        ],
    ],

    'support-tickets' => [
        // moved to the Modules/SupportTicket module
    ],
];
