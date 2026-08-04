<?php

declare(strict_types=1);

return [

    'returns' => [
        'name' => 'orderreturn::app.vendor-acl.returns.returns',
        'sort' => 150,
        'permissions' => [
            ['key' => 'returns.show', 'name' => 'orderreturn::app.vendor-acl.returns.show'],
            ['key' => 'returns.inspect', 'name' => 'orderreturn::app.vendor-acl.returns.inspect'],
        ],
    ],

];
