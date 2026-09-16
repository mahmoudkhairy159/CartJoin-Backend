<?php

declare(strict_types=1);

use Modules\Tenant\App\Models\Tenant;

return [
    /*
    | The application owns identity, membership, and status policy. Stancl is
    | deliberately limited to its tenant contract, lifecycle, validation
    | helpers, and shared-database Eloquent scope.
    */
    'tenant_model' => Tenant::class,
    'id_generator' => null,
    'domain_model' => null,
    'central_domains' => [],

    /* Single shared database: no DB/cache/filesystem/queue bootstrappers. */
    'bootstrappers' => [],

    'database' => [
        'central_connection' => env('DB_CONNECTION'),
        'template_tenant_connection' => null,
        'prefix' => '',
        'suffix' => '',
        'managers' => [],
    ],

    'cache' => ['tag_base' => 'tenant'],
    'filesystem' => [
        'suffix_base' => 'tenant',
        'disks' => [],
        'root_override' => [],
        'suffix_storage_path' => false,
        'asset_helper_tenancy' => false,
    ],
    'redis' => [
        'prefix_base' => 'tenant',
        'prefixed_connections' => [],
    ],

    'features' => [],
    'routes' => false,
    'unscoped_route_prefixes' => [
        'user-api.area.',
        'user-api.currencies.',
        'tenant-api.area.',
        'tenant-api.currencies.',
        'vendor-api.area.',
        'vendor-api.currencies.',
        'vendor-api.auth.',
        // Tenant-workspace discovery itself: the endpoint that tells the
        // frontend which X-Tenant-ID it may even send, so it must work with
        // only a valid JWT and no resolved tenant workspace yet.
        'vendor-api.tenant-workspaces.',
    ],
    'migration_parameters' => [],
    'seeder_parameters' => [],
    'background_work' => [
        'release_delay_seconds' => 300,
        'max_hold_hours' => 168,
    ],
    'backfill_reports' => [
        'path' => storage_path('app/tenancy-backfills'),
        'retention_days' => (int) env('TENANCY_BACKFILL_REPORT_RETENTION_DAYS', 365),
    ],

    /* One emergency rollback switch; enabled requests have one enforcement path. */
    'enabled' => env('TENANCY_PACKAGE_ENABLED', false),
];
