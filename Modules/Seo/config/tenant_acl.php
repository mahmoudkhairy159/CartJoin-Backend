<?php

declare(strict_types=1);

return [

    // Tenant-admin surface: full management of redirects, meta, settings,
    // and manual sitemap regeneration.
    'seo' => [
        'name' => 'seo::app.tenant-acl.seo.seo',
        'sort' => 180,
        'permissions' => [
            ['key' => 'seo.redirects.manage', 'name' => 'seo::app.tenant-acl.seo.redirects-manage'],
            ['key' => 'seo.meta.manage', 'name' => 'seo::app.tenant-acl.seo.meta-manage'],
            ['key' => 'seo.settings.manage', 'name' => 'seo::app.tenant-acl.seo.settings-manage'],
            ['key' => 'seo.sitemap.regenerate', 'name' => 'seo::app.tenant-acl.seo.sitemap-regenerate'],
        ],
    ],

];
