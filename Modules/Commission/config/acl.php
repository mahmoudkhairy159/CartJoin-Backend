<?php

declare(strict_types=1);

/**
 * Admin (platform) ACL — cross-tenant read + permissioned adjustment.
 * Merged into the global 'acl' key.
 */
return [
    'commission' => [
        'name' => 'commission::app.acl.groups.commissions',
        'sort' => 160,
        'permissions' => [
            ['key' => 'commission.show', 'name' => 'commission::app.acl.commission.show'],
            ['key' => 'commission.report', 'name' => 'commission::app.acl.commission.report'],
            ['key' => 'commission.adjust', 'name' => 'commission::app.acl.commission.adjust'],
        ],
    ],
    'commission-rules' => [
        'name' => 'commission::app.acl.groups.commission-rules',
        'sort' => 161,
        'permissions' => [
            ['key' => 'commission-rules.show', 'name' => 'commission::app.acl.commission.show'],
        ],
    ],
];
