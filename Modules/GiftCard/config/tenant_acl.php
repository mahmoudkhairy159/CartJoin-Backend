<?php

declare(strict_types=1);

return [
    'gift-cards' => [
        'name' => 'giftcard::app.acl.groups.gift-cards',
        'sort' => 190,
        'permissions' => [
            ['key' => 'gift-cards.show', 'name' => 'giftcard::app.acl.gift-cards.show'],
            ['key' => 'gift-cards.create', 'name' => 'giftcard::app.acl.gift-cards.create'],
            ['key' => 'gift-cards.cancel', 'name' => 'giftcard::app.acl.gift-cards.cancel'],
            ['key' => 'gift-cards.suspend', 'name' => 'giftcard::app.acl.gift-cards.suspend'],
            ['key' => 'gift-cards.adjust', 'name' => 'giftcard::app.acl.gift-cards.adjust'],
            ['key' => 'gift-cards.resume', 'name' => 'giftcard::staff.acl_resume'],
            ['key' => 'gift-cards.approve', 'name' => 'giftcard::staff.acl_approve'],
            ['key' => 'gift-cards.export', 'name' => 'giftcard::app.acl.gift-cards.export'],
            ['key' => 'gift-cards.liability-report', 'name' => 'giftcard::app.acl.gift-cards.liability-report'],
        ],
    ],
    'gift-card-policies' => [
        'name' => 'giftcard::app.acl.groups.gift-card-policies',
        'sort' => 191,
        'permissions' => [
            ['key' => 'gift-card-policies.show', 'name' => 'giftcard::app.acl.gift-card-policies.show'],
            ['key' => 'gift-card-policies.update', 'name' => 'giftcard::app.acl.gift-card-policies.update'],
        ],
    ],
    'gift-card-operations' => [
        'name' => 'giftcard::operations.acl_group',
        'sort' => 192,
        'permissions' => [
            ['key' => 'gift-cards.reconciliation.show', 'name' => 'giftcard::operations.reconciliation_show'],
            ['key' => 'gift-cards.reconciliation.manage', 'name' => 'giftcard::operations.reconciliation_manage'],
            ['key' => 'gift-cards.security.show', 'name' => 'giftcard::operations.security_show'],
            ['key' => 'gift-cards.security.manage', 'name' => 'giftcard::operations.security_manage'],
            ['key' => 'gift-cards.delivery-manage', 'name' => 'giftcard::operations.delivery_manage'],
            ['key' => 'gift-cards.purchase-offers.show', 'name' => 'giftcard::operations.offers_show'],
            ['key' => 'gift-cards.purchase-offers.manage', 'name' => 'giftcard::operations.offers_manage'],
            ['key' => 'gift-cards.purchase-reversals.manage', 'name' => 'giftcard::operations.purchase_reversals_manage'],
        ],
    ],
];
