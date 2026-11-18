<?php

declare(strict_types=1);

return [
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
            [
                'key' => 'notifications.resend',
                'name' => 'notification::app.notifications.resend',
            ],
        ],
    ],
];
