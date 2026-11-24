<?php

declare(strict_types=1);

return [
    'notification-campaigns' => [
        'name' => 'notification::campaign.name',
        'sort' => 121,
        'permissions' => [
            ['key' => 'notification-campaigns.show', 'name' => 'notification::campaign.view'],
            ['key' => 'notification-campaigns.manage', 'name' => 'notification::campaign.manage'],
            ['key' => 'notification-campaigns.send', 'name' => 'notification::campaign.send'],
            ['key' => 'notification-campaigns.cancel', 'name' => 'notification::campaign.cancel'],
        ],
    ],
    'notifications' => [
        'name' => 'notification::app.notifications.notifications',
        'sort' => 120,
        'permissions' => [
            [
                'key' => 'notifications.show',
                'name' => 'notification::app.notifications.show',
            ],

            [
                'key' => 'notifications.update',
                'name' => 'notification::app.notifications.update',
            ],
            [
                'key' => 'notifications.destroy',
                'name' => 'notification::app.notifications.destroy',
            ],
            [
                'key' => 'notifications.send',
                'name' => 'notification::app.notifications.send',
            ],
            ['key' => 'notifications.broadcast-all', 'name' => 'notification::campaign.broadcast_all'],
            [
                'key' => 'notifications.resend',
                'name' => 'notification::app.notifications.resend',
            ],
        ],
    ],
];
