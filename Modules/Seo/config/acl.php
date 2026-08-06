<?php

declare(strict_types=1);

return [

    // Platform-admin surface (read-only cross-tenant oversight). Mutations
    // are the tenant's responsibility per the doc's actor description.
    'seo' => [
        'name' => 'seo::app.acl.seo.seo',
        'sort' => 180,
        'permissions' => [
            ['key' => 'seo.redirects.show', 'name' => 'seo::app.acl.seo.redirects-show'],
            ['key' => 'seo.meta.show', 'name' => 'seo::app.acl.seo.meta-show'],
        ],
    ],

];
