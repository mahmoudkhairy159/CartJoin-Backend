<?php

declare(strict_types=1);

/*
 * Tenant Admin permission keys for the Cms module (REQ-043-006).
 *
 * `cms-pages.publish` is separate from `cms-pages.update` on purpose: an
 * editor may draft content without holding the authority to put it live.
 */

return [
    'cms-pages' => [
        'name' => 'cms::app.cms-pages.cms-pages',
        'sort' => 50,
        'permissions' => [
            [
                'key' => 'cms-pages.show',
                'name' => 'cms::app.cms-pages.show',
            ],
            [
                'key' => 'cms-pages.create',
                'name' => 'cms::app.cms-pages.create',
            ],
            [
                'key' => 'cms-pages.update',
                'name' => 'cms::app.cms-pages.update',
            ],
            [
                'key' => 'cms-pages.publish',
                'name' => 'cms::app.cms-pages.publish',
            ],
            [
                'key' => 'cms-pages.destroy',
                'name' => 'cms::app.cms-pages.destroy',
            ],
        ],
    ],

    'content-blocks' => [
        'name' => 'cms::app.content-blocks.content-blocks',
        'sort' => 51,
        'permissions' => [
            [
                'key' => 'content-blocks.show',
                'name' => 'cms::app.content-blocks.show',
            ],
            [
                'key' => 'content-blocks.create',
                'name' => 'cms::app.content-blocks.create',
            ],
            [
                'key' => 'content-blocks.update',
                'name' => 'cms::app.content-blocks.update',
            ],
            [
                'key' => 'content-blocks.destroy',
                'name' => 'cms::app.content-blocks.destroy',
            ],
        ],
    ],

    'navigation-menus' => [
        'name' => 'cms::app.navigation-menus.navigation-menus',
        'sort' => 52,
        'permissions' => [
            [
                'key' => 'navigation-menus.show',
                'name' => 'cms::app.navigation-menus.show',
            ],
            [
                'key' => 'navigation-menus.create',
                'name' => 'cms::app.navigation-menus.create',
            ],
            [
                'key' => 'navigation-menus.update',
                'name' => 'cms::app.navigation-menus.update',
            ],
            [
                'key' => 'navigation-menus.destroy',
                'name' => 'cms::app.navigation-menus.destroy',
            ],
        ],
    ],
];
