<?php

declare(strict_types=1);

return [

    'returns' => [
        'name' => 'orderreturn::app.tenant-acl.returns.returns',
        'sort' => 150,
        'permissions' => [
            ['key' => 'returns.show', 'name' => 'orderreturn::app.tenant-acl.returns.show'],
            ['key' => 'returns.update', 'name' => 'orderreturn::app.tenant-acl.returns.update'],
            ['key' => 'returns.approve', 'name' => 'orderreturn::app.tenant-acl.returns.approve'],
            ['key' => 'returns.reject', 'name' => 'orderreturn::app.tenant-acl.returns.reject'],
            ['key' => 'returns.cancel', 'name' => 'orderreturn::app.tenant-acl.returns.cancel'],
            ['key' => 'returns.mark_received', 'name' => 'orderreturn::app.tenant-acl.returns.mark-received'],
            ['key' => 'returns.restock', 'name' => 'orderreturn::app.tenant-acl.returns.restock'],
            ['key' => 'returns.refund', 'name' => 'orderreturn::app.tenant-acl.returns.refund'],
            ['key' => 'returns.exchange', 'name' => 'orderreturn::app.tenant-acl.returns.exchange'],
            ['key' => 'return_policy.manage', 'name' => 'orderreturn::app.tenant-acl.returns.policy-manage'],
        ],
    ],

];
