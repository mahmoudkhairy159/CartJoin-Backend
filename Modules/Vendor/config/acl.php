<?php

declare(strict_types=1);

/**
 * Platform-admin ACL tree for the Vendor module.
 *
 * Merged into the global `acl` config key by the VendorServiceProvider and
 * consumed by core()->getACL() / the admin role editor.
 */
return [
    'vendors' => [
        'name' => 'vendor::app.admin.vendors.vendors',
        'sort' => 53,
        'permissions' => [
            [
                'key' => 'vendors.show',
                'name' => 'vendor::app.admin.vendors.show',
            ],
            [
                'key' => 'vendors.create',
                'name' => 'vendor::app.admin.vendors.create',
            ],
            [
                'key' => 'vendors.update',
                'name' => 'vendor::app.admin.vendors.update',
            ],
            [
                'key' => 'vendors.destroy',
                'name' => 'vendor::app.admin.vendors.destroy',
            ],
            [
                'key' => 'vendors.export',
                'name' => 'vendor::app.admin.vendors.export',
            ],
            [
                'key' => 'vendors.import',
                'name' => 'vendor::app.admin.vendors.import',
            ],
        ],
    ],

    'tenant-vendors' => [
        'name' => 'vendor::app.admin.tenant_vendors.tenant_vendors',
        'sort' => 54,
        'permissions' => [
            [
                'key' => 'tenant-vendors.show',
                'name' => 'vendor::app.admin.tenant_vendors.show',
            ],
            [
                'key' => 'tenant-vendors.create',
                'name' => 'vendor::app.admin.tenant_vendors.create',
            ],
            [
                'key' => 'tenant-vendors.approve',
                'name' => 'vendor::app.admin.tenant_vendors.approve',
            ],
            [
                'key' => 'tenant-vendors.suspend',
                'name' => 'vendor::app.admin.tenant_vendors.suspend',
            ],
            [
                'key' => 'tenant-vendors.pending',
                'name' => 'vendor::app.admin.tenant_vendors.pending',
            ],
            [
                'key' => 'tenant-vendors.reject',
                'name' => 'vendor::app.admin.tenant_vendors.reject',
            ],
            [
                'key' => 'tenant-vendors.commission-update',
                'name' => 'vendor::app.admin.tenant_vendors.commission_update',
            ],
        ],
    ],

    'vendor-documents' => [
        'name' => 'vendor::app.admin.vendor_documents.vendor_documents',
        'sort' => 55,
        'permissions' => [
            [
                'key' => 'vendor-documents.show',
                'name' => 'vendor::app.admin.vendor_documents.show',
            ],
            [
                'key' => 'vendor-documents.create',
                'name' => 'vendor::app.admin.vendor_documents.create',
            ],
            [
                'key' => 'vendor-documents.update',
                'name' => 'vendor::app.admin.vendor_documents.update',
            ],
            [
                'key' => 'vendor-documents.destroy',
                'name' => 'vendor::app.admin.vendor_documents.destroy',
            ],
            [
                'key' => 'vendor-documents.approve',
                'name' => 'vendor::app.admin.vendor_documents.approve',
            ],
            [
                'key' => 'vendor-documents.reject',
                'name' => 'vendor::app.admin.vendor_documents.reject',
            ],
        ],
    ],

    'vendor-payout-accounts' => [
        'name' => 'vendor::app.admin.vendor_payout_accounts.vendor_payout_accounts',
        'sort' => 56,
        'permissions' => [
            [
                'key' => 'vendor-payout-accounts.show',
                'name' => 'vendor::app.admin.vendor_payout_accounts.show',
            ],
            [
                'key' => 'vendor-payout-accounts.create',
                'name' => 'vendor::app.admin.vendor_payout_accounts.create',
            ],
            [
                'key' => 'vendor-payout-accounts.update',
                'name' => 'vendor::app.admin.vendor_payout_accounts.update',
            ],
            [
                'key' => 'vendor-payout-accounts.destroy',
                'name' => 'vendor::app.admin.vendor_payout_accounts.destroy',
            ],
            [
                'key' => 'vendor-payout-accounts.verify',
                'name' => 'vendor::app.admin.vendor_payout_accounts.verify',
            ],
        ],
    ],
];
