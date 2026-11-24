<?php

declare(strict_types=1);

return [
    'tenant' => [
        'storefront' => [
            'catalog-quick-filters' => [
                'label' => 'Storefront catalog quick filters',
                'description' => 'Allow this store to opt into catalog quick filters when included in an eligible release.',
            ],
        ],
        'catalog' => [
            'import' => [
                'label' => 'Catalog import',
                'description' => 'Start a new bulk product import from the store dashboard.',
            ],
            'export' => [
                'label' => 'Catalog spreadsheet export',
                'description' => 'Download a new spreadsheet export of the store catalog.',
            ],
        ],
        'questions' => [
            'answer' => ['label' => 'Store product answers', 'description' => 'Post a store answer to a product question.'],
        ],
        'coupons' => [
            'create' => ['label' => 'Create coupons', 'description' => 'Create a new coupon for this store.'],
        ],
        'flash-sales' => [
            'create' => ['label' => 'Create flash sales', 'description' => 'Create a new flash sale for this store.'],
        ],
        'webhooks' => [
            'create' => ['label' => 'Create webhook subscriptions', 'description' => 'Register a new outbound webhook for this store.'],
        ],
        'reviews' => [
            'respond' => [
                'label' => 'Store replies to reviews',
                'description' => 'Post a store reply to a product review.',
            ],
        ],
    ],
    'vendor' => [
        'questions' => [
            'answer' => ['label' => 'Vendor product answers', 'description' => 'Answer a question about this vendor’s product in the active workspace.'],
        ],
        'reviews' => [
            'respond' => [
                'label' => 'Vendor replies to reviews',
                'description' => 'Post a vendor reply to a product review in an approved Marketplace workspace.',
            ],
        ],
    ],
    'customer' => [
        'reviews' => [
            'create' => ['label' => 'Submit product reviews', 'description' => 'Post a new review for an eligible purchase.'],
            'vote' => ['label' => 'Vote on product reviews', 'description' => 'Submit a helpfulness vote on an eligible review.'],
        ],
        'questions' => [
            'ask' => ['label' => 'Ask product questions', 'description' => 'Submit a new question about a product in this store.'],
        ],
        'wishlist' => [
            'add' => [
                'label' => 'Save to wishlist',
                'description' => 'Add a product to the customer’s wishlist in this store.',
            ],
        ],
        'stock-watch' => [
            'subscribe' => [
                'label' => 'Back-in-stock alerts',
                'description' => 'Subscribe to a stock alert for a product variant in this store.',
            ],
        ],
    ],
    'vendor_requires_marketplace' => 'Vendor features require a Marketplace package.',
];
