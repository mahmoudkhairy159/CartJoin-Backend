<?php

declare(strict_types=1);

/**
 * Platform-admin Wallet permission catalog (T041).
 * Merged into config('acl') in WalletServiceProvider::registerConfig().
 */
return [
    'wallet-platform' => [
        'name' => 'wallet::app.acl.groups.wallet-platform',
        'sort' => 230,
        'permissions' => [
            ['key' => 'wallet.overview.show', 'name' => 'wallet::app.acl.wallet-platform.overview-show'],
            ['key' => 'wallet.reconciliation.show', 'name' => 'wallet::app.acl.wallet-platform.reconciliation-review'],
            ['key' => 'wallet.accounts.compliance-freeze', 'name' => 'wallet::app.acl.wallet-platform.compliance-freeze'],
            ['key' => 'wallet.accounts.compliance-unfreeze', 'name' => 'wallet::app.acl.wallet-platform.compliance-unfreeze'],
        ],
    ],
];
