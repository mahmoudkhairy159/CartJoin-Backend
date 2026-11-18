<?php

declare(strict_types=1);

/**
 * Vendor-portal ACL tree (vendor-api guard).
 *
 * Merged into the global `vendor-acl` config key by FaqsServiceProvider.
 * The vendor surface is read-only (index/show only — see routes/vendor-api.php),
 * so only the show permission is exposed here.
 */
return [

    'faqs' => [
        'name' => 'faqs::app.faqs.faqs',
        'sort' => 40,
        'permissions' => [
            [
                'key' => 'faqs.show',
                'name' => 'faqs::app.faqs.show',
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
        ],
    ],

];
