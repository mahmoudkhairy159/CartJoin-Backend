<?php

return [
    'vehicle_brands' => [
        'name' => 'vehicle::app.vehicle_brands.vehicle_brands',
        'sort' => 40,
        'permissions' => [
            [
                'key' => 'vehicle-brands.show',
                'name' => 'vehicle::app.vehicle_brands.show',
            ],
            [
                'key' => 'vehicle-brands.create',
                'name' => 'vehicle::app.vehicle_brands.create',
            ],
            [
                'key' => 'vehicle-brands.update',
                'name' => 'vehicle::app.vehicle_brands.update',
            ],
            [
                'key' => 'vehicle-brands.destroy',
                'name' => 'vehicle::app.vehicle_brands.destroy',
            ],
            [
                'key' => 'vehicle-brands.reorder',
                'name' => 'vehicle::app.vehicle_brands.reorder',
            ],
        ],
    ],
    'vehicle_models' => [
        'name' => 'vehicle::app.vehicle_models.vehicle_models',
        'sort' => 41,
        'permissions' => [
            [
                'key' => 'vehicle-models.show',
                'name' => 'vehicle::app.vehicle_models.show',
            ],
            [
                'key' => 'vehicle-models.create',
                'name' => 'vehicle::app.vehicle_models.create',
            ],
            [
                'key' => 'vehicle-models.update',
                'name' => 'vehicle::app.vehicle_models.update',
            ],
            [
                'key' => 'vehicle-models.destroy',
                'name' => 'vehicle::app.vehicle_models.destroy',
            ],
            [
                'key' => 'vehicle-models.reorder',
                'name' => 'vehicle::app.vehicle_models.reorder',
            ],
        ],
    ],

    'vehicle_model_types' => [
        'name' => 'vehicle::app.vehicle_model_types.vehicle_types',
        'sort' => 42,
        'permissions' => [
            [
                'key' => 'vehicle-types.show',
                'name' => 'vehicle::app.vehicle_model_types.show',
            ],
            [
                'key' => 'vehicle-types.create',
                'name' => 'vehicle::app.vehicle_model_types.create',
            ],
            [
                'key' => 'vehicle-types.update',
                'name' => 'vehicle::app.vehicle_model_types.update',
            ],
            [
                'key' => 'vehicle-types.destroy',
                'name' => 'vehicle::app.vehicle_model_types.destroy',
            ],
            [
                'key' => 'vehicle-types.reorder',
                'name' => 'vehicle::app.vehicle_model_types.reorder',
            ],
        ],
    ],

    'attributes' => [
        'name' => 'vehicle::app.attributes.attributes',
        'sort' => 45,
        'permissions' => [
            [
                'key' => 'attributes.show',
                'name' => 'vehicle::app.attributes.show',
            ],
            [
                'key' => 'attributes.create',
                'name' => 'vehicle::app.attributes.create',
            ],
            [
                'key' => 'attributes.update',
                'name' => 'vehicle::app.attributes.update',
            ],
            [
                'key' => 'attributes.destroy',
                'name' => 'vehicle::app.attributes.destroy',
            ],
            [
                'key' => 'attributes.reorder',
                'name' => 'vehicle::app.attributes.reorder',
            ],
        ],
    ],

    'vehicles' => [
        'name' => 'vehicle::app.vehicles.vehicles',
        'sort' => 43,
        'permissions' => [
            [
                'key' => 'vehicles.show',
                'name' => 'vehicle::app.vehicles.show',
            ],
            [
                'key' => 'vehicles.create',
                'name' => 'vehicle::app.vehicles.create',
            ],
            [
                'key' => 'vehicles.update',
                'name' => 'vehicle::app.vehicles.update',
            ],
            [
                'key' => 'vehicles.approve',
                'name' => 'vehicle::app.vehicle.approve',
            ],
            [
                'key' => 'vehicles.update-attributes',
                'name' => 'vehicle::app.vehicle.update-attributes',
            ],
            [
                'key' => 'vehicles.destroy',
                'name' => 'vehicle::app.vehicles.destroy',
            ],
            [
                'key' => 'vehicles.reorder',
                'name' => 'vehicle::app.vehicles.reorder',
            ],
            [
                'key' => 'vehicles.export',
                'name' => 'vehicle::app.vehicles.export',
            ],
        ],
    ],

    'special_options' => [
        'name' => 'vehicle::app.special_options.special_options',
        'sort' => 47,
        'permissions' => [
            [
                'key' => 'special-options.show',
                'name' => 'vehicle::app.special_options.show',
            ],
            [
                'key' => 'special-options.create',
                'name' => 'vehicle::app.special_options.create',
            ],
            [
                'key' => 'special-options.update',
                'name' => 'vehicle::app.special_options.update',
            ],
            [
                'key' => 'special-options.destroy',
                'name' => 'vehicle::app.special_options.destroy',
            ],
            [
                'key' => 'special-options.reorder',
                'name' => 'vehicle::app.special_options.reorder',
            ],
        ],
    ],

];
