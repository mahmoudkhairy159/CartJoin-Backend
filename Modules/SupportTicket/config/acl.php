<?php

declare(strict_types=1);

return [

    'support-tickets' => [
        'name' => 'supportticket::app.support-tickets.support-tickets',
        'sort' => 62,
        'permissions' => [
            [
                'key' => 'support-tickets.show',
                'name' => 'supportticket::app.support-tickets.show',
            ],
            [
                'key' => 'support-tickets.update',
                'name' => 'supportticket::app.support-tickets.update',
            ],
            [
                'key' => 'support-tickets.export',
                'name' => 'supportticket::app.support-tickets.export',
            ],
        ],
    ],

];
