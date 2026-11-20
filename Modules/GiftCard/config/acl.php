<?php

declare(strict_types=1);

return ['gift-cards' => ['name' => 'giftcard::app.acl.groups.gift-cards', 'sort' => 190, 'permissions' => [
    ['key' => 'gift-cards.show', 'name' => 'giftcard::app.acl.gift-cards.show'],
    ['key' => 'gift-cards.reconcile', 'name' => 'giftcard::app.acl.gift-cards.reconcile'],
    ['key' => 'gift-cards.security-monitor', 'name' => 'giftcard::app.acl.gift-cards.security-monitor'],
    ['key' => 'gift-cards.reconciliation.manage', 'name' => 'giftcard::operations.reconciliation_manage'],
    ['key' => 'gift-cards.security.manage', 'name' => 'giftcard::operations.security_manage'],
]]];
