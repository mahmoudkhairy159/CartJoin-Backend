<?php

declare(strict_types=1);

return [
    'taxes' => [
        'name' => 'tax::app.taxes.taxes',
        'sort' => 50,
        'permissions' => [
            ['key' => 'taxes.show', 'name' => 'tax::app.taxes.show'],
            ['key' => 'taxes.create', 'name' => 'tax::app.taxes.create'],
            ['key' => 'taxes.update', 'name' => 'tax::app.taxes.update'],
            ['key' => 'taxes.destroy', 'name' => 'tax::app.taxes.destroy'],
            ['key' => 'taxes.export', 'name' => 'tax::app.taxes.export'],
        ],
    ],
];
