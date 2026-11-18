<?php

declare(strict_types=1);

/**
 * Platform-admin ACL tree for the VendorAdmin module.
 *
 * Merged into the global `acl` config key by the VendorAdminServiceProvider
 * and consumed by core()->getACL() / the admin role editor.
 */
return [
    'vendor-admins' => [
        'name' => 'vendoradmin::app.admin.vendor_admins.vendor_admins',
        'sort' => 55,
        'permissions' => [
            [
                'key' => 'vendor-admins.show',
                'name' => 'vendoradmin::app.admin.vendor_admins.show',
            ],
            [
                'key' => 'vendor-admins.create',
                'name' => 'vendoradmin::app.admin.vendor_admins.create',
            ],
            [
                'key' => 'vendor-admins.update',
                'name' => 'vendoradmin::app.admin.vendor_admins.update',
            ],
            [
                'key' => 'vendor-admins.destroy',
                'name' => 'vendoradmin::app.admin.vendor_admins.destroy',
            ],
            [
                'key' => 'vendor-admins.export',
                'name' => 'vendoradmin::app.admin.vendor_admins.export',
            ],
            [
                'key' => 'vendor-admins.import',
                'name' => 'vendoradmin::app.admin.vendor_admins.import',
            ],
        ],
    ],

    'vendor-roles' => [
        'name' => 'vendoradmin::app.admin.vendor_roles.vendor_roles',
        'sort' => 56,
        'permissions' => [
            [
                'key' => 'vendor-roles.show',
                'name' => 'vendoradmin::app.admin.vendor_roles.show',
            ],
            [
                'key' => 'vendor-roles.create',
                'name' => 'vendoradmin::app.admin.vendor_roles.create',
            ],
            [
                'key' => 'vendor-roles.update',
                'name' => 'vendoradmin::app.admin.vendor_roles.update',
            ],
            [
                'key' => 'vendor-roles.destroy',
                'name' => 'vendoradmin::app.admin.vendor_roles.destroy',
            ],
        ],
    ],
];
