<?php

declare(strict_types=1);

return [
    'order-drafts' => [
        'name' => 'invoice::drafts.title',
        'sort' => 154,
        'permissions' => [
            ['key' => 'order-drafts.manage', 'name' => 'invoice::drafts.manage'],
        ],
    ],

    'invoices' => [
        'name' => 'invoice::app.tenant-acl.invoices.invoices',
        'sort' => 155,
        'permissions' => [
            ['key' => 'invoices.show', 'name' => 'invoice::app.tenant-acl.invoices.show'],
            ['key' => 'invoices.issue', 'name' => 'invoice::app.tenant-acl.invoices.issue'],
            ['key' => 'invoices.cancel', 'name' => 'invoice::app.tenant-acl.invoices.cancel'],
            ['key' => 'invoices.export', 'name' => 'invoice::app.tenant-acl.invoices.export'],
        ],
    ],

    'credit-notes' => [
        'name' => 'invoice::app.tenant-acl.credit-notes.credit-notes',
        'sort' => 156,
        'permissions' => [
            ['key' => 'credit-notes.show', 'name' => 'invoice::app.tenant-acl.credit-notes.show'],
        ],
    ],

    'invoice-settings' => [
        'name' => 'invoice::app.tenant-acl.invoice-settings.invoice-settings',
        'sort' => 157,
        'permissions' => [
            ['key' => 'invoice-settings.manage', 'name' => 'invoice::app.tenant-acl.invoice-settings.manage'],
        ],
    ],

    'invoice-sequences' => [
        'name' => 'invoice::audit.permission-title',
        'sort' => 158,
        'permissions' => [
            ['key' => 'invoice-sequences.show', 'name' => 'invoice::audit.permission-show'],
        ],
    ],

];
