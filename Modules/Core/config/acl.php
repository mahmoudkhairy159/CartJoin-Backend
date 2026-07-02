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

    // "contact-messages" => moved to the Modules/ContactMessage module
    // "reports" => moved to the Modules/ContactMessage module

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

    // 'support-tickets' => moved to the Modules/SupportTicket module

];
