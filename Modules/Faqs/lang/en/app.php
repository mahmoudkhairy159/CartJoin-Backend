<?php

declare(strict_types=1);

return [
    'faqs' => [
        'faqs' => 'FAQs',
        'show' => 'View FAQs',
        'create' => 'Create a FAQ',
        'update' => 'Update a FAQ',
        'destroy' => 'Delete a FAQ',
        'export' => 'Export FAQs',
        'created-successfully' => 'FAQ created successfully',
        'updated-successfully' => 'FAQ updated successfully',
        'deleted-successfully' => 'FAQ deleted successfully',
        'is-active-updated-successfully' => 'FAQ status updated successfully',
        'reordered-successfully' => 'FAQs reordered successfully',
        'not-found' => 'FAQ not found',
        'created-failed' => 'FAQ creation failed',
        'updated-failed' => 'FAQ update failed',
        'deleted-failed' => 'FAQ deletion failed',
    ],
    'faq-categories' => [
        'faq-categories' => 'FAQ Categories',
        'show' => 'View FAQ categories',
        'create' => 'Create a FAQ Category',
        'update' => 'Update a FAQ Category',
        'destroy' => 'Delete a FAQ Category',
        'export' => 'Export FAQ categories',
        'created-successfully' => 'FAQ category created successfully',
        'updated-successfully' => 'FAQ category updated successfully',
        'deleted-successfully' => 'FAQ category deleted successfully',
        'is-active-updated-successfully' => 'FAQ category status updated successfully',
        'not-found' => 'FAQ category not found',
        'created-failed' => 'FAQ category creation failed',
        'updated-failed' => 'FAQ category update failed',
        'deleted-failed' => 'FAQ category deletion failed',
    ],
    'publication' => [
        'translation-required' => 'Complete the English and Arabic translations before publishing.',
        'category-required' => 'Select an active FAQ category from this store.',
        'move-category-required' => 'Choose a category for the destination store when moving this FAQ.',
        'category-in-use' => 'Move or delete the FAQs in this category before deleting it.',
        'category-tenant-immutable' => 'An FAQ category belongs to its original store.',
        'general-must-stay-active' => 'This store’s General FAQ category must stay active.',
    ],
    'helpfulness' => [
        'session-required' => 'A browsing session is required to submit feedback.',
    ],
    'export' => [
        'no_faqs_found' => 'No FAQs found matching the specified criteria.',
        'no_faq_categories_found' => 'No FAQ categories found matching the specified criteria.',
        'failed_to_start' => 'Failed to start export process.',
    ],
];
