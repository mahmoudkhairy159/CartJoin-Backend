<?php

declare(strict_types=1);

return [
    'recommendations' => [
        'name' => 'recommendationengine::app.recommendations.recommendations',
        'sort' => 70,
        'permissions' => [
            [
                'key' => 'recommendations.show',
                'name' => 'recommendationengine::app.recommendations.show',
            ],
            [
                'key' => 'recommendations.manage',
                'name' => 'recommendationengine::app.recommendations.manage',
            ],
        ],
    ],
];
