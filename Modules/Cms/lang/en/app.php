<?php

declare(strict_types=1);

return [
    'cms-pages' => [
        'cms-pages' => 'CMS Pages',
        'show' => 'View CMS pages',
        'create' => 'Create a CMS Page',
        'update' => 'Update a CMS Page',
        'publish' => 'Publish or Archive a CMS Page',
        'destroy' => 'Delete a CMS Page',
        'moderate' => 'Moderate a CMS Page',
        'created-successfully' => 'CMS page created successfully',
        'updated-successfully' => 'CMS page updated successfully',
        'deleted-successfully' => 'CMS page deleted successfully',
        'status-updated-successfully' => 'CMS page status updated successfully',
        'moderated-successfully' => 'CMS page archived by platform moderation',
        'not-found' => 'CMS page not found',
        'invalid-transition' => 'A CMS page cannot move from :from to :to.',
        'slug-taken' => 'The slug ":slug" is already used by another page.',
        'statuses' => [
            'draft' => 'Draft',
            'published' => 'Published',
            'archived' => 'Archived',
        ],
    ],

    'content-blocks' => [
        'content-blocks' => 'Content Blocks',
        'show' => 'View content blocks',
        'create' => 'Create a Content Block',
        'update' => 'Update a Content Block',
        'destroy' => 'Delete a Content Block',
        'moderate' => 'Moderate a Content Block',
        'created-successfully' => 'Content block created successfully',
        'updated-successfully' => 'Content block updated successfully',
        'deleted-successfully' => 'Content block deleted successfully',
        'is-active-updated-successfully' => 'Content block status updated successfully',
        'moderated-successfully' => 'Content block deactivated by platform moderation',
        'not-found' => 'Content block not found',
        'types' => [
            'html' => 'HTML',
            'text' => 'Plain text',
            'markdown' => 'Markdown',
        ],
    ],

    'navigation-menus' => [
        'navigation-menus' => 'Navigation Menus',
        'show' => 'View navigation menus',
        'create' => 'Create a Navigation Menu',
        'update' => 'Update a Navigation Menu',
        'destroy' => 'Delete a Navigation Menu',
        'moderate' => 'Moderate a Navigation Menu',
        'created-successfully' => 'Navigation menu created successfully',
        'updated-successfully' => 'Navigation menu updated successfully',
        'deleted-successfully' => 'Navigation menu deleted successfully',
        'is-active-updated-successfully' => 'Navigation menu status updated successfully',
        'moderated-successfully' => 'Navigation menu deactivated by platform moderation',
        'not-found' => 'Navigation menu not found',
        'unknown-link-target' => 'The selected link target does not exist.',
        'link-types' => [
            'cms_page' => 'CMS page',
            'category' => 'Category',
            'external' => 'External link',
            'none' => 'No link',
        ],
    ],
];
