<?php

declare(strict_types=1);

/**
 * Vendor-portal ACL tree (vendor-api guard) for the Settings module.
 *
 * Merged into the global `vendor-acl` config key by SettingsServiceProvider.
 * Read-only by design (REQ-032-004): a vendor admin may VIEW the commercial
 * terms of their active tenant workspace, never write them. No `.manage`
 * key exists here, and no write route is registered on the vendor surface —
 * the absence is the enforcement.
 */
return [

    'settings' => [
        'name' => 'settings::app.vendor-acl.settings.settings',
        'sort' => 80,
        'permissions' => [
            [
                'key' => 'settings.show',
                'name' => 'settings::app.vendor-acl.settings.show',
            ],
        ],
    ],

];
