<?php

declare(strict_types=1);

return [
    'audit-logs' => [
        'name' => 'auditlog::app.acl.audit-logs',
        'sort' => 240,
        'permissions' => [
            ['key' => 'audit-logs.show', 'name' => 'auditlog::app.acl.show'],
            ['key' => 'audit-logs.export', 'name' => 'auditlog::app.acl.export'],
        ],
    ],
];
