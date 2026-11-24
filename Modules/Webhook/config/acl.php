<?php

declare(strict_types=1);

return [
    'webhooks' => [
        'name' => 'webhook::app.acl.webhooks',
        'sort' => 285,
        'permissions' => [
            ['key' => 'webhook-deliveries.diagnostics', 'name' => 'webhook::app.acl.diagnostics'],
            ['key' => 'webhook-deliveries.show', 'name' => 'webhook::app.acl.deliveries-show'],
            ['key' => 'webhooks.block', 'name' => 'webhook::app.acl.block'],
            ['key' => 'webhooks.unblock', 'name' => 'webhook::app.acl.unblock'],
        ],
    ],
];
