<?php

declare(strict_types=1);

/**
 * Vendor-portal ACL tree (vendor-api guard).
 *
 * Merged into the global `vendor-acl` config key by the VendorAdminServiceProvider
 * and consumed by core()->getVendorACL() / the vendor role editor.
 */
return [
    'my-vendor' => [
        'name' => 'vendoradmin::app.vendor.my_vendor.my_vendor',
        'sort' => 10,
        'permissions' => [
            [
                'key' => 'my-vendor.show',
                'name' => 'vendoradmin::app.vendor.my_vendor.show',
            ],
            [
                'key' => 'my-vendor.update',
                'name' => 'vendoradmin::app.vendor.my_vendor.update',
            ],
        ],
    ],

    'vendor-staff' => [
        'name' => 'vendoradmin::app.vendor.vendor_staff.vendor_staff',
        'sort' => 11,
        'permissions' => [
            [
                'key' => 'vendor-staff.show',
                'name' => 'vendoradmin::app.vendor.vendor_staff.show',
            ],
            [
                'key' => 'vendor-staff.create',
                'name' => 'vendoradmin::app.vendor.vendor_staff.create',
            ],
            [
                'key' => 'vendor-staff.update',
                'name' => 'vendoradmin::app.vendor.vendor_staff.update',
            ],
            [
                'key' => 'vendor-staff.destroy',
                'name' => 'vendoradmin::app.vendor.vendor_staff.destroy',
            ],
            [
                'key' => 'vendor-staff.export',
                'name' => 'vendoradmin::app.vendor.vendor_staff.export',
            ],
            [
                'key' => 'vendor-staff.import',
                'name' => 'vendoradmin::app.vendor.vendor_staff.import',
            ],
        ],
    ],

    'vendor-roles' => [
        'name' => 'vendoradmin::app.vendor.vendor_roles.vendor_roles',
        'sort' => 12,
        'permissions' => [
            [
                'key' => 'vendor-roles.show',
                'name' => 'vendoradmin::app.vendor.vendor_roles.show',
            ],
            [
                'key' => 'vendor-roles.create',
                'name' => 'vendoradmin::app.vendor.vendor_roles.create',
            ],
            [
                'key' => 'vendor-roles.update',
                'name' => 'vendoradmin::app.vendor.vendor_roles.update',
            ],
            [
                'key' => 'vendor-roles.destroy',
                'name' => 'vendoradmin::app.vendor.vendor_roles.destroy',
            ],
        ],
    ],
];
