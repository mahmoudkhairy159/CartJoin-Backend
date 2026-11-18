<?php

declare(strict_types=1);

/**
 * Vendor-portal ACL tree (vendor-api guard) for the Vendor module.
 *
 * Merged into the global `vendor-acl` config key by VendorServiceProvider
 * and consumed by core()->getVendorACL() / the vendor role editor. Owns the
 * vendor-portal permission keys that Vendor's own controllers gate on:
 * `vendor-documents.*` (index/show/create) and `vendor-payout-accounts.*`
 * (full CRUD). Closes the registry-completeness gap (`030-vendor-audit`
 * REQ-030-004 / Principle IV).
 *
 * Ownership note: `my-vendor.*` (vendor profile self-service) is owned by
 * `Modules/VendorAdmin/config/vendor_acl.php`, NOT here — VendorAdmin owns
 * vendor *staff/role/profile* permissions; Vendor owns the *resource*
 * permissions its controllers gate on. Keeping them separate matches the
 * project convention that each module ships the ACL config for the keys its
 * own controllers use.
 */
return [
    'vendor-documents' => [
        'name' => 'vendor::app.vendor.vendor_documents.vendor_documents',
        'sort' => 20,
        'permissions' => [
            [
                'key' => 'vendor-documents.show',
                'name' => 'vendor::app.vendor.vendor_documents.show',
            ],
            [
                'key' => 'vendor-documents.create',
                'name' => 'vendor::app.vendor.vendor_documents.create',
            ],
        ],
    ],

    'vendor-payout-accounts' => [
        'name' => 'vendor::app.vendor.vendor_payout_accounts.vendor_payout_accounts',
        'sort' => 21,
        'permissions' => [
            [
                'key' => 'vendor-payout-accounts.show',
                'name' => 'vendor::app.vendor.vendor_payout_accounts.show',
            ],
            [
                'key' => 'vendor-payout-accounts.create',
                'name' => 'vendor::app.vendor.vendor_payout_accounts.create',
            ],
            [
                'key' => 'vendor-payout-accounts.update',
                'name' => 'vendor::app.vendor.vendor_payout_accounts.update',
            ],
            [
                'key' => 'vendor-payout-accounts.destroy',
                'name' => 'vendor::app.vendor.vendor_payout_accounts.destroy',
            ],
        ],
    ],
];
