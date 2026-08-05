<?php

declare(strict_types=1);

/**
 * Vendor ACL — read-only. The vendor surface has NO write routes by
 * construction. Merged into the global 'vendor-acl' key.
 */
return [
    'settlements' => [
        'name' => 'settlementpayout::app.acl.groups.settlements',
        'sort' => 160,
        'permissions' => [
            ['key' => 'settlements.show', 'name' => 'settlementpayout::app.acl.settlements.show'],
            ['key' => 'settlements.export', 'name' => 'settlementpayout::app.acl.settlements.export'],
        ],
    ],
    'payouts' => [
        'name' => 'settlementpayout::app.acl.groups.payouts',
        'sort' => 161,
        'permissions' => [
            ['key' => 'payouts.show', 'name' => 'settlementpayout::app.acl.payouts.show'],
        ],
    ],
];
