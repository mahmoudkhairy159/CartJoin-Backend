<?php

declare(strict_types=1);

// REQ-023-002: tenant-surface permission catalog for the Area module.
//
// Constitution Principle IV (Layered Guards and RBAC) requires every module
// exposing a tenant surface to ship config/tenant_acl.php. Area's tenant
// surface is read-only today (index/show/getByCountryId/getByStateId), and
// those existing routes intentionally carry NO permission middleware in this
// audit — adding the keys here is a structural compliance fix only, not a
// behavior change. The read '.show' keys below are registered for future use
// should the business later decide to permission-gate tenant reads; nothing
// references them from a route yet, so wiring is intentionally absent.
//
// Merged into the platform 'tenant-acl' config key by
// AreaServiceProvider::registerConfig(), mirroring config/acl.php's shape.

return [

    'countries' => [
        'name' => 'area::app.tenant-acl.countries.countries',
        'sort' => 20,
        'permissions' => [
            [
                'key' => 'countries.show',
                'name' => 'area::app.tenant-acl.countries.show',
            ],
        ],
    ],

    'states' => [
        'name' => 'area::app.tenant-acl.states.states',
        'sort' => 21,
        'permissions' => [
            [
                'key' => 'states.show',
                'name' => 'area::app.tenant-acl.states.show',
            ],
        ],
    ],

    'cities' => [
        'name' => 'area::app.tenant-acl.cities.cities',
        'sort' => 22,
        'permissions' => [
            [
                'key' => 'cities.show',
                'name' => 'area::app.tenant-acl.cities.show',
            ],
        ],
    ],

];
