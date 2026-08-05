<?php

declare(strict_types=1);

/**
 * Admin (platform) ACL — cross-tenant reads, reconciliation, payout holds.
 * Merged into the global 'acl' key.
 */
return [
    'settlements' => [
        'name' => 'settlementpayout::app.acl.groups.settlements',
        'sort' => 170,
        'permissions' => [
            ['key' => 'settlements.show-all', 'name' => 'settlementpayout::app.acl.settlements.show-all'],
        ],
    ],
    'payouts' => [
        'name' => 'settlementpayout::app.acl.groups.payouts',
        'sort' => 171,
        'permissions' => [
            ['key' => 'payouts.show-all', 'name' => 'settlementpayout::app.acl.payouts.show-all'],
            ['key' => 'payouts.reconcile', 'name' => 'settlementpayout::app.acl.payouts.reconcile'],
            ['key' => 'payouts.hold', 'name' => 'settlementpayout::app.acl.payouts.hold'],
        ],
    ],
];
