<?php

declare(strict_types=1);

/*
 * Platform Admin permission keys for the Cms module (REQ-043-006).
 *
 * Read + moderate only: the platform never authors tenant content, so there
 * are deliberately no create/update/destroy keys here.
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
                'key' => 'cms-pages.moderate',
                'name' => 'cms::app.cms-pages.moderate',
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
                'key' => 'content-blocks.moderate',
                'name' => 'cms::app.content-blocks.moderate',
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
                'key' => 'navigation-menus.moderate',
                'name' => 'cms::app.navigation-menus.moderate',
            ],
        ],
    ],
];
