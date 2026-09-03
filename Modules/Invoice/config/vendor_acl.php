<?php

declare(strict_types=1);

return [

    'invoices' => [
        'name' => 'invoice::app.vendor-acl.invoices.invoices',
        'sort' => 155,
        'permissions' => [
            ['key' => 'invoices.show', 'name' => 'invoice::app.vendor-acl.invoices.show'],
        ],
    ],

];
