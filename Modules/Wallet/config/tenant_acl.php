<?php

declare(strict_types=1);

/**
 * Tenant-admin Wallet permission catalog (T041).
 * Merged into config('tenant-acl') in WalletServiceProvider::registerConfig().
 */
return [
    'wallet-accounts' => [
        'name' => 'wallet::app.acl.groups.wallet-accounts',
        'sort' => 230,
        'permissions' => [
            ['key' => 'wallet.cashback.manage', 'name' => 'wallet::app.cashback-policy'],
            ['key' => 'wallet.accounts.show', 'name' => 'wallet::app.acl.wallet-accounts.show'],
            ['key' => 'wallet.ledger.show', 'name' => 'wallet::app.acl.wallet-accounts.ledger-show'],
        ],
    ],
    'wallet-adjustments' => [
        'name' => 'wallet::app.acl.groups.wallet-adjustments',
        'sort' => 231,
        'permissions' => [
            ['key' => 'wallet.adjustments.request', 'name' => 'wallet::app.acl.wallet-adjustments.request'],
            ['key' => 'wallet.adjustments.approve', 'name' => 'wallet::app.acl.wallet-adjustments.approve'],
            ['key' => 'wallet.adjustments.reject', 'name' => 'wallet::app.acl.wallet-adjustments.reject'],
        ],
    ],
    'wallet-lifecycle' => [
        'name' => 'wallet::app.acl.groups.wallet-lifecycle',
        'sort' => 232,
        'permissions' => [
            ['key' => 'wallet.accounts.freeze', 'name' => 'wallet::app.acl.wallet-lifecycle.freeze'],
            ['key' => 'wallet.accounts.unfreeze', 'name' => 'wallet::app.acl.wallet-lifecycle.unfreeze'],
            ['key' => 'wallet.accounts.close', 'name' => 'wallet::app.acl.wallet-lifecycle.close'],
        ],
    ],
    'wallet-reports' => [
        'name' => 'wallet::app.acl.groups.wallet-reports',
        'sort' => 233,
        'permissions' => [
            ['key' => 'wallet.liability.show', 'name' => 'wallet::app.acl.wallet-reports.liability-show'],
            ['key' => 'wallet.reconciliation.show', 'name' => 'wallet::app.acl.wallet-reports.reconciliation-show'],
            ['key' => 'wallet.reconciliation.resolve', 'name' => 'wallet::app.acl.wallet-reports.reconciliation-resolve'],
            ['key' => 'wallet.exports.create', 'name' => 'wallet::app.acl.wallet-reports.exports-create'],
        ],
    ],
];
