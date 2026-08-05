<?php

declare(strict_types=1);

return [
    'loyalty-program' => [
        'name' => 'loyalty::app.acl.groups.loyalty-program',
        'sort' => 210,
        'permissions' => [
            ['key' => 'loyalty.program.show', 'name' => 'loyalty::app.acl.loyalty-program.show'],
            ['key' => 'loyalty.program.manage', 'name' => 'loyalty::app.acl.loyalty-program.manage'],
            ['key' => 'loyalty.program.activate', 'name' => 'loyalty::app.acl.loyalty-program.activate'],
        ],
    ],
    'loyalty-tiers' => [
        'name' => 'loyalty::app.acl.groups.loyalty-tiers',
        'sort' => 211,
        'permissions' => [
            ['key' => 'loyalty.tiers.show', 'name' => 'loyalty::app.acl.loyalty-tiers.show'],
            ['key' => 'loyalty.tiers.manage', 'name' => 'loyalty::app.acl.loyalty-tiers.manage'],
        ],
    ],
    'loyalty-accounts' => [
        'name' => 'loyalty::app.acl.groups.loyalty-accounts',
        'sort' => 212,
        'permissions' => [
            ['key' => 'loyalty.accounts.view', 'name' => 'loyalty::app.acl.loyalty-accounts.view'],
            ['key' => 'loyalty.accounts.manage-status', 'name' => 'loyalty::app.acl.loyalty-accounts.manage_status'],
            ['key' => 'loyalty.accounts.adjust', 'name' => 'loyalty::app.acl.loyalty-accounts.adjust'],
            ['key' => 'loyalty.accounts.approve-large-adjustment', 'name' => 'loyalty::app.acl.loyalty-accounts.approve_large_adjustment'],
        ],
    ],
    'loyalty-reports' => [
        'name' => 'loyalty::app.acl.groups.loyalty-reports',
        'sort' => 213,
        'permissions' => [
            ['key' => 'loyalty.liability.view', 'name' => 'loyalty::app.acl.loyalty-reports.liability-view'],
            ['key' => 'loyalty.reports.view', 'name' => 'loyalty::app.acl.loyalty-reports.view'],
            ['key' => 'loyalty.reconcile', 'name' => 'loyalty::app.acl.loyalty-reports.reconcile'],
            ['key' => 'loyalty.export', 'name' => 'loyalty::app.acl.loyalty-reports.export'],
        ],
    ],
];
