<?php

declare(strict_types=1);

return [
    'countries' => [
        'countries' => 'countries',
        'show' => 'Show countries',
        'export' => 'Export Countries',
        'create' => 'create a Country',
        'update' => 'update a Country',
        'destroy' => 'destroy a Country',
        'created-successfully' => 'Country created successfully',
        'updated-successfully' => 'Country updated successfully',
        'deleted-successfully' => 'Country deleted successfully',
        'is-active-updated-successfully' => 'Country status updated successfully',
        'created-failed' => 'Country created failed',
        'updated-failed' => 'Country updated failed',
        'deleted-failed' => 'Country deleted failed',
        'not-found' => 'Country not found',
    ],
    'states' => [
        'states' => 'States',
        'show' => 'Show States',
        'export' => 'Export States',
        'create' => 'create a State',
        'update' => 'update a State',
        'destroy' => 'destroy a State',
        'created-successfully' => 'State created successfully',
        'updated-successfully' => 'State updated successfully',
        'deleted-successfully' => 'State deleted successfully',
        'is-active-updated-successfully' => 'State status updated successfully',
        'created-failed' => 'State created failed',
        'updated-failed' => 'State updated failed',
        'deleted-failed' => 'State deleted failed',
        'not-found' => 'State not found',
    ],
    'cities' => [
        'cities' => 'Cities',
        'show' => 'Show Cities',
        'export' => 'Export Cities',
        'create' => 'create a City',
        'update' => 'update a City',
        'destroy' => 'destroy a City',
        'created-successfully' => 'City created successfully',
        'updated-successfully' => 'City updated successfully',
        'deleted-successfully' => 'City deleted successfully',
        'is-active-updated-successfully' => 'City status updated successfully',
        'created-failed' => 'City created failed',
        'updated-failed' => 'City updated failed',
        'deleted-failed' => 'City deleted failed',
        'not-found' => 'City not found',
    ],
    'export' => [
        'no_countries_found' => 'No countries found matching the specified criteria.',
        'no_states_found' => 'No states found matching the specified criteria.',
        'no_cities_found' => 'No cities found matching the specified criteria.',
        'failed_to_start' => 'Failed to start export process.',
    ],

    // Permission-catalog labels for the tenant surface (config/tenant_acl.php).
    // Nested one level per group so Laravel's dotted lookup resolves both the
    // group label (…tenant-acl.countries.countries) and each permission label
    // (…tenant-acl.countries.show).
    'tenant-acl' => [
        'countries' => [
            'countries' => 'Countries',
            'show' => 'Show Countries',
        ],
        'states' => [
            'states' => 'States',
            'show' => 'Show States',
        ],
        'cities' => [
            'cities' => 'Cities',
            'show' => 'Show Cities',
        ],
    ],

    // Permission-catalog labels for the vendor surface (config/vendor_acl.php).
    'vendor-acl' => [
        'countries' => [
            'countries' => 'Countries',
            'show' => 'Show Countries',
        ],
        'states' => [
            'states' => 'States',
            'show' => 'Show States',
        ],
        'cities' => [
            'cities' => 'Cities',
            'show' => 'Show Cities',
        ],
    ],
];
