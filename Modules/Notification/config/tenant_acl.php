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
];
