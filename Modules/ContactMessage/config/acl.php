<?php

return [

    'contact-messages' => [
        'name' => 'contactmessage::app.contact-messages.contact-messages',
        'sort' => 60,
        'permissions' => [
            [
                'key' => 'contact-messages.show',
                'name' => 'contactmessage::app.contact-messages.show',
            ],
            [
                'key' => 'contact-messages.update',
                'name' => 'contactmessage::app.contact-messages.update',
            ],
            [
                'key' => 'contact-messages.destroy',
                'name' => 'contactmessage::app.contact-messages.destroy',
            ],
        ],
    ],

    'reports' => [
        'name' => 'contactmessage::app.reports.reports',
        'sort' => 61,
        'permissions' => [
            [
                'key' => 'reports.contact-messages.show',
                'name' => 'contactmessage::app.reports.contact-messages.show',
            ],
            [
                'key' => 'reports.contact-messages.export',
                'name' => 'contactmessage::app.reports.contact-messages.export',
            ],
        ],
    ],

];
