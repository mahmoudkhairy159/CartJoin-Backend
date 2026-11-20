<?php

declare(strict_types=1);

/**
 * Tenant ACL — own-tenant settings, generation, review/approval, payout
 * lifecycle. Merged into the global 'tenant-acl' key.
 */
return [
    'settlement-payment-evidence' => [
        'name' => 'settlementpayout::app.payment-evidence.title',
        'sort' => 175,
        'permissions' => [
            ['key' => 'settlement-payment-evidence.show', 'name' => 'settlementpayout::app.payment-evidence.show'],
            ['key' => 'settlement-payment-evidence.submit', 'name' => 'settlementpayout::app.payment-evidence.submit'],
            ['key' => 'settlement-payment-evidence.review', 'name' => 'settlementpayout::app.payment-evidence.review'],
        ],
    ],
    'settlement-exceptions' => [
        'name' => 'settlementpayout::app.acl.groups.settlement-exceptions',
        'sort' => 173,
        'permissions' => [
            ['key' => 'settlement-exceptions.show', 'name' => 'settlementpayout::app.acl.settlement-exceptions.show'],
            ['key' => 'settlement-exceptions.review', 'name' => 'settlementpayout::app.acl.settlement-exceptions.review'],
            ['key' => 'settlement-exceptions.approve-subsidy', 'name' => 'settlementpayout::app.acl.settlement-exceptions.approve-subsidy'],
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
            ['key' => 'settlements.roll-forward', 'name' => 'settlementpayout::app.acl.settlements.roll-forward'],
            ['key' => 'settlements.adjust', 'name' => 'settlementpayout::app.acl.settlements.adjust'],
            ['key' => 'settlements.export', 'name' => 'settlementpayout::app.acl.settlements.export'],
        ],
    ],
    'payout-reconciliation' => [
        'name' => 'settlementpayout::app.acl.groups.payout-reconciliation',
        'sort' => 174,
        'permissions' => [
            ['key' => 'payout-reconciliation.show', 'name' => 'settlementpayout::app.acl.payout-reconciliation.show'],
            ['key' => 'payout-reconciliation.import', 'name' => 'settlementpayout::app.acl.payout-reconciliation.import'],
            ['key' => 'payout-reconciliation.review', 'name' => 'settlementpayout::app.acl.payout-reconciliation.review'],
            ['key' => 'payout-reconciliation.post-return', 'name' => 'settlementpayout::app.acl.payout-reconciliation.post-return'],
        ],
    ],
    'payouts' => [
        'name' => 'settlementpayout::app.acl.groups.payouts',
        'sort' => 172,
        'permissions' => [
            ['key' => 'payouts.show', 'name' => 'settlementpayout::app.acl.payouts.show'],
            ['key' => 'payouts.update', 'name' => 'settlementpayout::app.acl.payouts.update'],
            ['key' => 'payouts.verify-evidence', 'name' => 'settlementpayout::app.acl.payouts.verify-evidence'],
            ['key' => 'payouts.retry', 'name' => 'settlementpayout::app.acl.payouts.retry'],
        ],
    ],
];
