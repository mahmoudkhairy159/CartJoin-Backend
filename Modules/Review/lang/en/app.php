<?php

declare(strict_types=1);

return [
    'invitation' => [
        'title' => 'Review your purchase',
        'message' => 'You can share feedback on products you received from this store.',
    ],
    'report-reasons' => [
        'Spam' => 'Spam or fake review',
        'Abuse' => 'Abusive content',
        'PersonalInformation' => 'Personal information',
        'Other' => 'Other',
    ],

    'reviews' => [
        'restored' => 'Review returned to the moderation queue.',
        'list-retrieved' => 'Reviews retrieved.',
        'retrieved' => 'Review retrieved.',
        'submitted' => 'Review submitted.',
        'updated' => 'Review updated.',
        'deleted' => 'Review deleted.',
        'voted' => 'Vote recorded.',
        'image-uploaded' => 'Image uploaded.',
        'approved' => 'Review approved.',
        'rejected' => 'Review rejected.',
        'responded' => 'Reply posted.',
        'taken-down' => 'Review taken down.',
        'summary-retrieved' => 'Rating summary retrieved.',
        'settings-retrieved' => 'Review settings retrieved.',
    ],

    'questions' => [
        'list-retrieved' => 'Questions retrieved.',
        'retrieved' => 'Question retrieved.',
        'asked' => 'Question asked.',
        'published' => 'Question published.',
        'answered' => 'Question answered.',
    ],

    'review-status' => [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'hidden' => 'Hidden',
    ],

    'question-status' => [
        'pending' => 'Pending',
        'published' => 'Published',
        'hidden' => 'Hidden',
    ],

    'vote-type' => [
        'helpful' => 'Helpful',
        'not-helpful' => 'Not Helpful',
    ],

    'conflicts' => [
        'stale_revision' => 'This review has changed. Reload it before trying again.',
        'invalid_transition' => 'This action is unavailable for the current review status.',
        'media_processing' => 'Wait for the images to finish processing and reload the review.',
        'platform_hold' => 'This review is currently hidden by the platform.',
    ],

    'errors' => [
        'not-found' => 'Review not found.',
        'verified-purchase-required' => 'A delivered order line is required to review this product.',
        'order-item-not-delivered' => 'This order line does not belong to a delivered order you own for this product.',
        'already-reviewed' => 'You have already reviewed this product.',
        'not-vendor-product' => 'This review is not on one of your products.',
        'already-replied' => 'A vendor reply has already been posted on this review.',
        'invalid-image' => 'The uploaded file is not a valid image.',
        'too-many-images' => 'A review may have at most :max images.',
    ],

    'notifications' => [
        'review-request-title' => 'How was your order?',
        'review-request-message' => 'You can review :count of your purchases: :products. Tell us what you think.',
        'submitted-title' => 'A review is awaiting moderation',
        'submitted-message' => 'A new review on product #:product_id needs moderation.',
        'approved-title' => 'Your review was approved',
        'approved-message' => 'Your review is now visible on the storefront.',
        'rejected-title' => 'Your review was not approved',
        'rejected-message' => 'Your review was rejected: :reason',
        'rejected-default-reason' => 'does not meet our review guidelines',
        'reply-title' => 'Someone replied to your review',
        'reply-message' => 'A merchant has responded to your review.',
    ],

    'acl' => [
        'reviews' => [
            'reviews' => 'Reviews',
            'show' => 'View reviews',
            'takedown' => 'Take Down Reviews',
        ],
    ],

    'tenant-acl' => [
        'reviews' => [
            'reviews' => 'Reviews',
            'show' => 'View reviews',
            'approve' => 'Approve reviews',
            'reject' => 'Reject reviews',
            'respond' => 'Respond to Reviews',
            'export' => 'Export reviews',
            'settings-manage' => 'Manage review settings',
        ],
    ],

    'vendor-acl' => [
        'reviews' => [
            'reviews' => 'Reviews',
            'show' => 'View reviews',
            'respond' => 'Respond to Reviews',
        ],
    ],

];
