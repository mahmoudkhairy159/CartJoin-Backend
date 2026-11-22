<?php

declare(strict_types=1);

return [
    'name' => 'Tenant',
    'merchant_lifecycle_source_is_test' => false,
    'support_sessions_enabled' => env('TENANT_SUPPORT_SESSIONS_ENABLED', false),

    // PERF-001: named queues for export/import-preview jobs (never the
    // default queue). Shared by Tenant and TenantBranch export/import flows.
    'queues' => [
        'exports' => 'exports',
        'imports' => 'imports',
    ],

    // Hours a completed export/import-preview job's result stays downloadable.
    'export_job_expiry_hours' => 24,

    'export_disk' => 'local',
];
