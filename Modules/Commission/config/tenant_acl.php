<?php

declare(strict_types=1);

/**
 * Tenant ACL — own-tenant rule management, preview, manual adjustments.
 * Merged into the global 'tenant-acl' key.
 */
return [
    'commission-rules' => [
        'name' => 'commission::app.acl.groups.commission-rules',
        'sort' => 160,
        'permissions' => [
            ['key' => 'commission.manage', 'name' => 'commission::app.acl.commission.manage'],
        ],
    ],
    'commissions' => [
        'name' => 'commission::app.acl.groups.commissions',
        'sort' => 161,
        'permissions' => [
            ['key' => 'commission.show', 'name' => 'commission::app.acl.commission.show'],
            ['key' => 'commission.adjust', 'name' => 'commission::app.acl.commission.adjust'],
        ],
    ],
];
