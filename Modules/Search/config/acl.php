<?php

declare(strict_types=1);

/**
 * Admin ACL tree (admin-api guard) for the Search module.
 *
 * Merged into the global `acl` config key by SearchServiceProvider.
 */
return [

    'search-query-log' => [
        'name' => 'search::app.acl.search-query-log.search-query-log',
        'sort' => 90,
        'permissions' => [
            [
                'key' => 'search-query-log.show',
                'name' => 'search::app.acl.search-query-log.show',
            ],
        ],
    ],

];
