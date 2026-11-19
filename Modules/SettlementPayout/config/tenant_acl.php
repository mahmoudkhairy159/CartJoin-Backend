<?php

declare(strict_types=1);

/**
 * Tenant ACL — own-tenant settings, generation, review/approval, payout
 * lifecycle. Merged into the global 'tenant-acl' key.
 */
return [
    'settlement-exceptions' => [
        'name' => 'settlementpayout::app.acl.groups.settlement-exceptions',
        'sort' => 173,
        'permissions' => [
            ['key' => 'settlement-exceptions.show', 'name' => 'settlementpayout::app.acl.settlement-exceptions.show'],
            ['key' => 'settlement-exceptions.review', 'name' => 'settlementpayout::app.acl.settlement-exceptions.review'],
        ],
    ],
    'settlement-settings' => [
        'name' => 'settlementpayout::app.acl.groups.settlement-settings',
        'sort' => 170,
        'permissions' => [
            ['key' => 'settlement-settings.show', 'name' => 'settlementpayout::app.acl.settlement-settings.show'],
            ['key' => 'settlement-settings.update', 'name' => 'settlementpayout::app.acl.settlement-settings.update'],
        ],
    ],
    'settlements' => [
        'name' => 'settlementpayout::app.acl.groups.settlements',
        'sort' => 171,
        'permissions' => [
            ['key' => 'settlements.show', 'name' => 'settlementpayout::app.acl.settlements.show'],
            ['key' => 'settlements.create', 'name' => 'settlementpayout::app.acl.settlements.create'],
            ['key' => 'settlements.approve', 'name' => 'settlementpayout::app.acl.settlements.approve'],
            ['key' => 'settlements.dispute', 'name' => 'settlementpayout::app.acl.settlements.dispute'],
            ['key' => 'settlements.resolve-dispute', 'name' => 'settlementpayout::app.acl.settlements.resolve-dispute'],
            ['key' => 'settlements.adjust', 'name' => 'settlementpayout::app.acl.settlements.adjust'],
            ['key' => 'settlements.export', 'name' => 'settlementpayout::app.acl.settlements.export'],
        ],
    ],
    'payouts' => [
        'name' => 'settlementpayout::app.acl.groups.payouts',
        'sort' => 172,
        'permissions' => [
            ['key' => 'payouts.show', 'name' => 'settlementpayout::app.acl.payouts.show'],
            ['key' => 'payouts.update', 'name' => 'settlementpayout::app.acl.payouts.update'],
            ['key' => 'payouts.retry', 'name' => 'settlementpayout::app.acl.payouts.retry'],
        ],
    ],
];
