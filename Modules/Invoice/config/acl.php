<?php

declare(strict_types=1);

return [

    'invoices' => [
        'name' => 'invoice::app.acl.invoices.invoices',
        'sort' => 155,
        'permissions' => [
            ['key' => 'invoices.show', 'name' => 'invoice::app.acl.invoices.show'],
            ['key' => 'invoices.export', 'name' => 'invoice::app.acl.invoices.export'],
        ],
    ],

];
