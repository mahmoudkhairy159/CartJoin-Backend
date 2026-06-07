<?php

return [
    'drivers' => [
        'name' => 'driver::app.drivers.drivers',
        'sort' => 30,
        'permissions' => [
            [
                'key' => 'drivers.show',
                'name' => 'driver::app.drivers.show',
            ],
            [
                'key' => 'drivers.create',
                'name' => 'driver::app.drivers.create',
            ],
            [
                'key' => 'drivers.update',
                'name' => 'driver::app.drivers.update',
            ],
            [
                'key' => 'drivers.destroy',
                'name' => 'driver::app.drivers.destroy',
            ],
            [
                'key' => 'drivers.export',
                'name' => 'driver::app.drivers.export',
            ],
        ],
    ],

];
