<?php

declare(strict_types=1);

return ['gift-cards' => ['name' => 'giftcard::app.acl.groups.gift-cards', 'sort' => 190, 'permissions' => array_map(fn (string $action) => ['key' => 'gift-cards.'.$action, 'name' => 'giftcard::app.acl.gift-cards.'.$action], ['show', 'create', 'cancel', 'suspend', 'adjust', 'export', 'liability-report'])],
    'gift-card-policies' => ['name' => 'giftcard::app.acl.groups.gift-card-policies', 'sort' => 191, 'permissions' => array_map(fn (string $action) => ['key' => 'gift-card-policies.'.$action, 'name' => 'giftcard::app.acl.gift-card-policies.'.$action], ['show', 'update'])]];
