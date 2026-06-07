<?php

return [
    'service_centers' => [
        'name' => 'maintenance::app.service_centers.service_centers',
        'sort' => 110,
        'permissions' => [
            [
                'key' => 'service_centers.show',
                'name' => 'maintenance::app.service_centers.show',
            ],
            [
                'key' => 'service_centers.create',
                'name' => 'maintenance::app.service_centers.create',
            ],
            [
                'key' => 'service_centers.update',
                'name' => 'maintenance::app.service_centers.update',
            ],
            [
                'key' => 'service_centers.destroy',
                'name' => 'maintenance::app.service_centers.destroy',
            ],
            [
                'key' => 'service_centers.export',
                'name' => 'maintenance::app.service_centers.export',
            ],
        ],
    ],
    'gas_stations' => [
        'name' => 'maintenance::app.gas_stations.gas_stations',
        'sort' => 111,
        'permissions' => [
            [
                'key' => 'gas_stations.show',
                'name' => 'maintenance::app.gas_stations.show',
            ],
            [
                'key' => 'gas_stations.create',
                'name' => 'maintenance::app.gas_stations.create',
            ],
            [
                'key' => 'gas_stations.update',
                'name' => 'maintenance::app.gas_stations.update',
            ],
            [
                'key' => 'gas_stations.destroy',
                'name' => 'maintenance::app.gas_stations.destroy',
            ],
            [
                'key' => 'gas_stations.export',
                'name' => 'maintenance::app.gas_stations.export',
            ],
        ],
    ],
    'fuel_brands' => [
        'name' => 'maintenance::app.fuel_brands.fuel_brands',
        'sort' => 112,
        'permissions' => [
            [
                'key' => 'fuel_brands.show',
                'name' => 'maintenance::app.fuel_brands.show',
            ],
            [
                'key' => 'fuel_brands.create',
                'name' => 'maintenance::app.fuel_brands.create',
            ],
            [
                'key' => 'fuel_brands.update',
                'name' => 'maintenance::app.fuel_brands.update',
            ],
            [
                'key' => 'fuel_brands.destroy',
                'name' => 'maintenance::app.fuel_brands.destroy',
            ],
            [
                'key' => 'fuel_brands.export',
                'name' => 'maintenance::app.fuel_brands.export',
            ],
        ],
    ],
    'offices' => [
        'name' => 'maintenance::app.offices.offices',
        'sort' => 113,
        'permissions' => [
            [
                'key' => 'offices.show',
                'name' => 'maintenance::app.offices.show',
            ],
            [
                'key' => 'offices.create',
                'name' => 'maintenance::app.offices.create',
            ],
            [
                'key' => 'offices.update',
                'name' => 'maintenance::app.offices.update',
            ],
            [
                'key' => 'offices.destroy',
                'name' => 'maintenance::app.offices.destroy',
            ],
            [
                'key' => 'offices.export',
                'name' => 'maintenance::app.offices.export',
            ],
        ],
    ],
    'car_washes' => [
        'name' => 'maintenance::app.car_washes.car_washes',
        'sort' => 114,
        'permissions' => [
            [
                'key' => 'car_washes.show',
                'name' => 'maintenance::app.car_washes.show',
            ],
            [
                'key' => 'car_washes.create',
                'name' => 'maintenance::app.car_washes.create',
            ],
            [
                'key' => 'car_washes.update',
                'name' => 'maintenance::app.car_washes.update',
            ],
            [
                'key' => 'car_washes.destroy',
                'name' => 'maintenance::app.car_washes.destroy',
            ],
            [
                'key' => 'car_washes.export',
                'name' => 'maintenance::app.car_washes.export',
            ],
        ],
    ],
    'service_routes' => [
        'name' => 'maintenance::app.service_routes.service_routes',
        'sort' => 115,
        'permissions' => [
            [
                'key' => 'service_routes.show',
                'name' => 'maintenance::app.service_routes.show',
            ],
        ],
    ],
    'emergencies' => [
        'name' => 'maintenance::app.emergency.emergencies',
        'sort' => 116,
        'permissions' => [
            [
                'key' => 'emergencies.show',
                'name' => 'maintenance::app.emergency.show',
            ],
            [
                'key' => 'emergencies.assign_service_center',
                'name' => 'maintenance::app.emergency.assign_service_center',
            ],
            [
                'key' => 'emergencies.assign_supporter',
                'name' => 'maintenance::app.emergency.assign_supporter',
            ],
        ],
    ],
    'maintenance_routes' => [
        'name' => 'maintenance::app.maintenance_routes.maintenance_routes',
        'sort' => 117,
        'permissions' => [
            [
                'key' => 'maintenance_routes.show',
                'name' => 'maintenance::app.maintenance_routes.show',
            ],
            [
                'key' => 'maintenance_routes.create',
                'name' => 'maintenance::app.maintenance_routes.create',
            ],
            [
                'key' => 'maintenance_routes.update',
                'name' => 'maintenance::app.maintenance_routes.update',
            ],
            [
                'key' => 'maintenance_routes.destroy',
                'name' => 'maintenance::app.maintenance_routes.destroy',
            ],
            [
                'key' => 'maintenance_routes.accept',
                'name' => 'maintenance::app.maintenance_routes.accept',
            ],
            [
                'key' => 'maintenance_routes.reject',
                'name' => 'maintenance::app.maintenance_routes.reject',
            ],
            [
                'key' => 'maintenance_routes.export',
                'name' => 'maintenance::app.maintenance_routes.export',
            ],
        ],
    ],
];
