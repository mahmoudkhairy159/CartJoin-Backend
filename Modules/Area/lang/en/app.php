<?php

declare(strict_types=1);

return [
    'countries' => [
        'countries' => 'Countries',
        'show' => 'View countries',
        'export' => 'Export countries',
        'create' => 'Create a Country',
        'update' => 'Update a Country',
        'destroy' => 'Delete a country',
        'created-successfully' => 'Country created successfully',
        'updated-successfully' => 'Country updated successfully',
        'deleted-successfully' => 'Country deleted successfully',
        'is-active-updated-successfully' => 'Country status updated successfully',
        'created-failed' => 'Failed to create the country',
        'updated-failed' => 'Failed to update the country',
        'deleted-failed' => 'Failed to delete the country',
        'not-found' => 'Country not found',
    ],
    'states' => [
        'states' => 'States',
        'show' => 'View states',
        'export' => 'Export states',
        'create' => 'Create a State',
        'update' => 'Update a State',
        'destroy' => 'Delete a state',
        'created-successfully' => 'State created successfully',
        'updated-successfully' => 'State updated successfully',
        'deleted-successfully' => 'State deleted successfully',
        'is-active-updated-successfully' => 'State status updated successfully',
        'created-failed' => 'Failed to create the state',
        'updated-failed' => 'Failed to update the state',
        'deleted-failed' => 'Failed to delete the state',
        'not-found' => 'State not found',
    ],
    'cities' => [
        'cities' => 'Cities',
        'show' => 'View cities',
        'export' => 'Export cities',
        'create' => 'Create a City',
        'update' => 'Update a City',
        'destroy' => 'Delete a city',
        'created-successfully' => 'City created successfully',
        'updated-successfully' => 'City updated successfully',
        'deleted-successfully' => 'City deleted successfully',
        'is-active-updated-successfully' => 'City status updated successfully',
        'created-failed' => 'Failed to create the city',
        'updated-failed' => 'Failed to update the city',
        'deleted-failed' => 'Failed to delete the city',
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
            'show' => 'View countries',
        ],
        'states' => [
            'states' => 'States',
            'show' => 'View states',
        ],
        'cities' => [
            'cities' => 'Cities',
            'show' => 'View cities',
        ],
    ],

    // Permission-catalog labels for the vendor surface (config/vendor_acl.php).
    'vendor-acl' => [
        'countries' => [
            'countries' => 'Countries',
            'show' => 'View countries',
        ],
        'states' => [
            'states' => 'States',
            'show' => 'View states',
        ],
        'cities' => [
            'cities' => 'Cities',
            'show' => 'View cities',
        ],
    ],
];
