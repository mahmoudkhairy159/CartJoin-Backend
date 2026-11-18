<?php

declare(strict_types=1);

return [

    'faqs' => [
        'name' => 'faqs::app.faqs.faqs',
        'sort' => 40,
        'permissions' => [
            [
                'key' => 'faqs.show',
                'name' => 'faqs::app.faqs.show',
            ],
            [
                'key' => 'faqs.create',
                'name' => 'faqs::app.faqs.create',
            ],
            [
                'key' => 'faqs.update',
                'name' => 'faqs::app.faqs.update',
            ],
            [
                'key' => 'faqs.destroy',
                'name' => 'faqs::app.faqs.destroy',
            ],
            [
                'key' => 'faqs.export',
                'name' => 'faqs::app.faqs.export',
            ],
        ],
    ],

    'faq-categories' => [
        'name' => 'faqs::app.faq-categories.faq-categories',
        'sort' => 41,
        'permissions' => [
            [
                'key' => 'faq-categories.show',
                'name' => 'faqs::app.faq-categories.show',
            ],
            [
                'key' => 'faq-categories.create',
                'name' => 'faqs::app.faq-categories.create',
            ],
            [
                'key' => 'faq-categories.update',
                'name' => 'faqs::app.faq-categories.update',
            ],
            [
                'key' => 'faq-categories.destroy',
                'name' => 'faqs::app.faq-categories.destroy',
            ],
            [
                'key' => 'faq-categories.export',
                'name' => 'faqs::app.faq-categories.export',
            ],
        ],
    ],

];
