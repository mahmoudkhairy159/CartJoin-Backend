<?php

declare(strict_types=1);

/**
 * Vendor ACL — read-only. The vendor surface has NO write routes by
 * construction (and the service layer rejects writes regardless).
 * Merged into the global 'vendor-acl' key.
 */
return [
    'commissions' => [
        'name' => 'commission::app.acl.groups.commissions',
        'sort' => 150,
        'permissions' => [
            ['key' => 'commission.show', 'name' => 'commission::app.acl.commission.show'],
        ],
    ],
];
