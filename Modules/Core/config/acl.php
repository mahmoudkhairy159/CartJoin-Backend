<?php

return [

    'configs' => [
        'name' => 'core::app.configs.configs',
        'sort' => 70,
        'permissions' => [
            [
                'key' => 'configs.show',
                'name' => 'core::app.configs.show',
            ],
            [
                'key' => 'configs.update',
                'name' => 'core::app.configs.update',
            ],
        ],
    ],

    // "tags" => [
    //     "name" => __('core::app.tags.tags'),
    //     "sort" => 2,
    //     "permissions" =>  [
    //         [
    //             'key' => 'tags.show',
    //             'name' => __('core::app.tags.show'),
    //         ],
    //         [
    //             'key' => 'tags.create',
    //             'name' => __('core::app.tags.create'),
    //         ],
    //         [
    //             'key' => 'tags.update',
    //             'name' => __('core::app.tags.update'),
    //         ],
    //         [
    //             'key' => 'tags.destroy',
    //             'name' => __('core::app.tags.destroy'),
    //         ],
    //     ]
    // ],

    // "contact-messages" => [
    //     "name" => __('core::app.contact-messages.contact-messages'),
    //     "sort" => 2,
    //     "permissions" =>  [
    //         [
    //             'key' => 'contact-messages.show',
    //             'name' => __('core::app.contact-messages.show'),
    //         ],

    //         [
    //             'key' => 'contact-messages.update',
    //             'name' => __('core::app.contact-messages.update'),
    //         ],
    //         [
    //             'key' => 'contact-messages.destroy',
    //             'name' => __('core::app.contact-messages.destroy'),
    //         ],
    //     ]
    // ],

    // "reports" => [
    //     "name" => __('core::app.reports.reports'),
    //     "sort" => 2,
    //     "permissions" =>  [
    //         [
    //             'key' => 'reports.users.show',
    //             'name' => __('core::app.reports.users.show'),
    //         ],
    //         [
    //             'key' => 'reports.users.export',
    //             'name' => __('core::app.reports.users.export'),
    //         ],
    //         [
    //             'key' => 'reports.contact-messages.show',
    //             'name' => __('core::app.reports.contact-messages.show'),
    //         ],
    //         [
    //             'key' => 'reports.contact-messages.export',
    //             'name' => __('core::app.reports.contact-messages.export'),
    //         ],

    //     ]
    // ],

    'colors' => [
        'name' => 'core::app.colors.colors',
        'sort' => 71,
        'permissions' => [
            [
                'key' => 'colors.show',
                'name' => 'core::app.colors.show',
            ],
            [
                'key' => 'colors.create',
                'name' => 'core::app.colors.create',
            ],
            [
                'key' => 'colors.update',
                'name' => 'core::app.colors.update',
            ],
            [
                'key' => 'colors.destroy',
                'name' => 'core::app.colors.destroy',
            ],
        ],
    ],

    'support-tickets' => [
        'name' => 'core::app.support-tickets.support-tickets',
        'sort' => 72,
        'permissions' => [
            [
                'key' => 'support-tickets.show',
                'name' => 'core::app.support-tickets.show',
            ],
            [
                'key' => 'support-tickets.update',
                'name' => 'core::app.support-tickets.update',
            ],
        ],
    ],

];
