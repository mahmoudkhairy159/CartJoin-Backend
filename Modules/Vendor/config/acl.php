<?php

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
                'key' => 'tenant-vendors.approve',
                'name' => 'vendor::app.admin.tenant_vendors.approve',
            ],
            [
                'key' => 'tenant-vendors.suspend',
                'name' => 'vendor::app.admin.tenant_vendors.suspend',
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
];
