<?php

declare(strict_types=1);

return [
    'webhooks' => [
        'name' => 'webhook::app.acl.webhooks',
        'sort' => 285,
        'permissions' => [
            ['key' => 'webhooks.show', 'name' => 'webhook::app.acl.show'],
            ['key' => 'webhooks.create', 'name' => 'webhook::app.acl.create'],
            ['key' => 'webhooks.update', 'name' => 'webhook::app.acl.update'],
            ['key' => 'webhooks.destroy', 'name' => 'webhook::app.acl.destroy'],
            ['key' => 'webhooks.test', 'name' => 'webhook::app.acl.test'],
            ['key' => 'webhook-deliveries.diagnostics', 'name' => 'webhook::app.acl.diagnostics'],
            ['key' => 'webhook-deliveries.show', 'name' => 'webhook::app.acl.deliveries-show'],
            ['key' => 'webhook-deliveries.retry', 'name' => 'webhook::app.acl.deliveries-retry'],
        ],
    ],
];
