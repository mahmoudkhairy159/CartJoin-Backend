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
        // Carrier context is established only after signature verification and label ownership checks.
        'webhooks.shipping-providers.',
        // The sandbox account is fixed in configuration and the raw body is verified before any tenant lookup.
        'settlement-payout.adyen-sandbox.webhook',
        // Global platform catalog/application endpoints contain no private tenant commerce.
        'platform-api.plans.',
        'platform-api.discovery.',
        'platform-api.customer.',
        'platform-api.merchant-applications.',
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

    /*
     * Storefront subdomain aliases — host labels that resolve to a tenant
     * code when the request arrives on a non-tenant subdomain (e.g. the
     * flagship storefront lives on `cart-join.<domain>` rather than
     * `ten001.<domain>`). Resolvers (StorefrontTenantResolver and the
     * tenant-guard ResolvesTenantAuthContext trait) map these labels
     * through this table; values are lowercase tenant codes.
     */
    'storefront_channel_hosts' => json_decode((string) env('TENANCY_STOREFRONT_CHANNEL_HOSTS', '{}'), true) ?: [],

    'storefront_subdomain_aliases' => [
        'cart-join' => 'ten001',
        'tenant-cart-join' => 'ten001',
        'vendor-cart-join' => 'ten001',
        'admin-cart-join' => 'ten001',
        // The API host itself: direct curl/scripts hit login on
        // app-cart-join without an X-Tenant-ID header, and the strict
        // subdomain check would otherwise reject the label.
        'app-cart-join' => 'ten001',
    ],
];
