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

];
