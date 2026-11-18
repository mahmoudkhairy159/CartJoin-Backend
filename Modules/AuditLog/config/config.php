<?php

declare(strict_types=1);

return [
    'name' => 'AuditLog',
    'table' => 'audit_logs',
    'queue' => [
        'enabled' => (bool) env('AUDIT_LOG_QUEUE_ENABLED', true),
        'connection' => env('AUDIT_LOG_QUEUE_CONNECTION'),
        'name' => env('AUDIT_LOG_QUEUE', 'default'),
    ],
    'redacted_fields' => ['password', 'password_confirmation', 'token', 'secret', 'api_key'],
    'retention_years' => (int) env('AUDIT_LOG_RETENTION_YEARS', 2),
    'archive' => [
        'enabled' => (bool) env('AUDIT_LOG_ARCHIVE_ENABLED', false),
        'disk' => env('AUDIT_LOG_ARCHIVE_DISK', 'local'),
        'path' => env('AUDIT_LOG_ARCHIVE_PATH', 'audit-logs'),
    ],
];
