<?php

declare(strict_types=1);

/**
 * Tenant ACL tree (tenant-api guard) for the Search module.
 *
 * Merged into the global `tenant-acl` config key by SearchServiceProvider
 * (the key App\Helpers\Core::getTenantACL() reads).
 * A Tenant Admin acts only on their OWN tenant's query log.
 */
return [

    'search-query-log' => [
        'name' => 'search::app.tenant-acl.search-query-log.search-query-log',
        'sort' => 90,
        'permissions' => [
            [
                'key' => 'search-query-log.show',
                'name' => 'search::app.tenant-acl.search-query-log.show',
            ],
        ],
    ],

];
