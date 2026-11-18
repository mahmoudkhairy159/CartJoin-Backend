<?php

declare(strict_types=1);

return [
    'countries' => [
        'name' => 'area::app.countries.countries',
        'sort' => 20,
        'permissions' => [
            [
                'key' => 'countries.show',
                'name' => 'area::app.countries.show',
            ],
            [
                'key' => 'countries.export',
                'name' => 'area::app.countries.export',
            ],
            [
                'key' => 'countries.create',
                'name' => 'area::app.countries.create',
            ],
            [
                'key' => 'countries.update',
                'name' => 'area::app.countries.update',
            ],
            [
                'key' => 'countries.destroy',
                'name' => 'area::app.countries.destroy',
            ],
        ],
    ],
    'states' => [
        'name' => 'area::app.states.states',
        'sort' => 21,
        'permissions' => [
            [
                'key' => 'states.show',
                'name' => 'area::app.states.show',
            ],
            [
                'key' => 'states.export',
                'name' => 'area::app.states.export',
            ],
            [
                'key' => 'states.create',
                'name' => 'area::app.states.create',
            ],
            [
                'key' => 'states.update',
                'name' => 'area::app.states.update',
            ],
            [
                'key' => 'states.destroy',
                'name' => 'area::app.states.destroy',
            ],
        ],
    ],
    'cities' => [
        'name' => 'area::app.cities.cities',
        'sort' => 22,
        'permissions' => [
            [
                'key' => 'cities.show',
                'name' => 'area::app.cities.show',
            ],
            [
                'key' => 'cities.export',
                'name' => 'area::app.cities.export',
            ],
            [
                'key' => 'cities.create',
                'name' => 'area::app.cities.create',
            ],
            [
                'key' => 'cities.update',
                'name' => 'area::app.cities.update',
            ],
            [
                'key' => 'cities.destroy',
                'name' => 'area::app.cities.destroy',
            ],
        ],
    ],

];
