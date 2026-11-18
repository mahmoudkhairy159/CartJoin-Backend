<?php

declare(strict_types=1);

// REQ-023-003: vendor-surface permission catalog for the Area module.
//
// Constitution Principle IV (Layered Guards and RBAC) requires every module
// exposing a vendor surface to also ship config/vendor_acl.php. Area's vendor
// surface is read-only today (index/show/getByCountryId/getByStateId), and
// those existing routes intentionally carry NO permission middleware in this
// audit — adding the keys here is a structural compliance fix only, not a
// behavior change. The read keys below follow the platform's vendor convention
// ('vendor.{resource}.{action}', mirroring Modules/Core/config/vendor_acl.php)
// and are registered for future use; nothing references them from a route yet,
// so wiring is intentionally absent.
//
// Merged into the platform 'vendor-acl' config key by
// AreaServiceProvider::registerConfig(), mirroring config/acl.php's shape.

return [

    'countries' => [
        'name' => 'area::app.vendor-acl.countries.countries',
        'sort' => 20,
        'permissions' => [
            [
                'key' => 'vendor.countries.show',
                'name' => 'area::app.vendor-acl.countries.show',
            ],
        ],
    ],

    'states' => [
        'name' => 'area::app.vendor-acl.states.states',
        'sort' => 21,
        'permissions' => [
            [
                'key' => 'vendor.states.show',
                'name' => 'area::app.vendor-acl.states.show',
            ],
        ],
    ],

    'cities' => [
        'name' => 'area::app.vendor-acl.cities.cities',
        'sort' => 22,
        'permissions' => [
            [
                'key' => 'vendor.cities.show',
                'name' => 'area::app.vendor-acl.cities.show',
            ],
        ],
    ],

];
