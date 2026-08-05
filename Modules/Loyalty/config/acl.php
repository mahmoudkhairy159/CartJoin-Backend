<?php

declare(strict_types=1);

return [
    'loyalty' => [
        'name' => 'loyalty::app.acl.groups.loyalty-reports',
        'sort' => 210,
        'permissions' => [
            ['key' => 'loyalty.programs.show-all', 'name' => 'loyalty::app.acl.admin.programs-show-all'],
            ['key' => 'loyalty.reconcile', 'name' => 'loyalty::app.acl.loyalty-reports.reconcile'],
            ['key' => 'loyalty.risk-monitor', 'name' => 'loyalty::app.acl.admin.risk-monitor'],
        ],
    ],
];
