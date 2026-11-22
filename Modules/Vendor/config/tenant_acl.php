<?php

declare(strict_types=1);

/**
 * Tenant-surface ACL tree (tenant-api guard) for the Vendor module.
 *
 * Merged into the global `tenant-acl` config key by VendorServiceProvider
 * and consumed by core()->getTenantACL() / the tenant role editor. Every
 * `tenantPermission:` key referenced by a Vendor tenant-surface controller
 * (`tenant-vendors.*`, `vendor-payout-accounts.show`) ships here so a tenant
 * role can be granted it — closing the registry-completeness gap
 * (`030-vendor-audit` REQ-030-003 / Principle IV).
 *
 * Note: tenant-side vendor address access (`tenantPermission:tenant-vendors.show`)
 * is governed by the `tenant-vendors` group, not a separate `vendor-addresses`
 * group — addresses are read-only on the tenant surface under the vendor
 * approval umbrella.
 */
return [
    'tenant-vendors' => [
        'name' => 'vendor::app.tenant.tenant_vendors.tenant_vendors',
        'sort' => 40,
        'permissions' => [
            ['key' => 'tenant-vendors.fulfillment-update', 'name' => 'vendor::fulfillment.manage'],
            ['key' => 'tenant-vendors.placements-manage', 'name' => 'vendor::placement.manage'],
            ['key' => 'tenant-vendors.placements-verify', 'name' => 'vendor::placement.verify'],
            [
                'key' => 'tenant-vendors.show',
                'name' => 'vendor::app.tenant.tenant_vendors.show',
            ],
            [
                'key' => 'tenant-vendors.approve',
                'name' => 'vendor::app.tenant.tenant_vendors.approve',
            ],
            [
                'key' => 'tenant-vendors.suspend',
                'name' => 'vendor::app.tenant.tenant_vendors.suspend',
            ],
            [
                'key' => 'tenant-vendors.pending',
                'name' => 'vendor::app.tenant.tenant_vendors.pending',
            ],
            [
                'key' => 'tenant-vendors.reject',
                'name' => 'vendor::app.tenant.tenant_vendors.reject',
            ],
            [
                'key' => 'tenant-vendors.commission-update',
                'name' => 'vendor::app.tenant.tenant_vendors.commission_update',
            ],
        ],
    ],

    'vendor-payout-accounts' => [
        'name' => 'vendor::app.tenant.vendor_payout_accounts.vendor_payout_accounts',
        'sort' => 41,
        'permissions' => [
            [
                'key' => 'vendor-payout-accounts.show',
                'name' => 'vendor::app.tenant.vendor_payout_accounts.show',
            ],
        ],
    ],
];
