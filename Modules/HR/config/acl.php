<?php

return [
    'payslips' => [
        'name' => 'hr::app.admin.payslips.payslips',
        'sort' => 80,
        'permissions' => [
            [
                'key' => 'payslips.show',
                'name' => 'hr::app.admin.payslips.show',
            ],
            [
                'key' => 'payslips.create',
                'name' => 'hr::app.admin.payslips.create',
            ],
            [
                'key' => 'payslips.update',
                'name' => 'hr::app.admin.payslips.update',
            ],
            [
                'key' => 'payslips.destroy',
                'name' => 'hr::app.admin.payslips.destroy',
            ],
            [
                'key' => 'payslips.export',
                'name' => 'hr::app.admin.payslips.export',
            ],
        ],
    ],

    'resignation_requests' => [
        'name' => 'hr::app.admin.resignation_requests.resignation_requests',
        'sort' => 81,
        'permissions' => [
            [
                'key' => 'resignation_requests.show',
                'name' => 'hr::app.admin.resignation_requests.show',
            ],
            [
                'key' => 'resignation_requests.create',
                'name' => 'hr::app.admin.resignation_requests.create',
            ],
            [
                'key' => 'resignation_requests.update',
                'name' => 'hr::app.admin.resignation_requests.update',
            ],
            [
                'key' => 'resignation_requests.destroy',
                'name' => 'hr::app.admin.resignation_requests.destroy',
            ],
            [
                'key' => 'resignation_requests.export',
                'name' => 'hr::app.admin.resignation_requests.export',
            ],
        ],
    ],

    'leave_requests' => [
        'name' => 'hr::app.leave_requests.leave_requests',
        'sort' => 82,
        'permissions' => [
            [
                'key' => 'leave_requests.show',
                'name' => 'hr::app.leave_requests.show',
            ],
            [
                'key' => 'leave_requests.create',
                'name' => 'hr::app.leave_requests.create',
            ],
            [
                'key' => 'leave_requests.update',
                'name' => 'hr::app.leave_requests.update',
            ],
            [
                'key' => 'leave_requests.destroy',
                'name' => 'hr::app.leave_requests.destroy',
            ],
            [
                'key' => 'leave_requests.export',
                'name' => 'hr::app.leave_requests.export',
            ],
        ],
    ],

];
