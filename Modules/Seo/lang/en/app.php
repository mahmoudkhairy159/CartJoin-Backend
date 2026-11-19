<?php

declare(strict_types=1);

return [

    // -----------------------------------------------------------------
    // Enums
    // -----------------------------------------------------------------

    'entity-type' => [
        'product' => 'Product',
        'category' => 'Category',
        'page' => 'Page',
        'brand' => 'Brand',
    ],

    'redirect-type' => [
        'moved-permanently' => 'Permanent redirect (301)',
        'found' => 'Temporary redirect (302)',
    ],

    // -----------------------------------------------------------------
    // Redirects
    // -----------------------------------------------------------------

    'redirects' => [
        'list-retrieved' => 'Redirects retrieved.',
        'retrieved' => 'Redirect retrieved.',
        'created' => 'Redirect created.',
        'updated' => 'Redirect updated.',
        'deleted' => 'Redirect deleted.',
        'regenerated' => 'Sitemap regeneration scheduled.',
    ],

    // -----------------------------------------------------------------
    // Meta overrides
    // -----------------------------------------------------------------

    'meta' => [
        'retrieved' => 'SEO meta retrieved.',
        'updated' => 'SEO meta updated.',
        'list-retrieved' => 'SEO meta list retrieved.',
    ],

    // -----------------------------------------------------------------
    // Settings
    // -----------------------------------------------------------------

    'settings' => [
        'retrieved' => 'SEO settings retrieved.',
        'updated' => 'SEO settings updated.',
    ],

    // -----------------------------------------------------------------
    // Public surface
    // -----------------------------------------------------------------

    'public' => [
        'sitemap-not-generated' => 'Sitemap has not been generated yet.',
        'tenant-not-resolved' => 'Store could not be resolved.',
    ],

    // -----------------------------------------------------------------
    // Validation errors
    // -----------------------------------------------------------------

    'errors' => [
        'not-found' => 'SEO resource not found.',
        'loop-detected' => 'This redirect would create a loop.',
        'duplicate-from-path' => 'A redirect from this path already exists.',
        'invalid-entity-type' => 'Unsupported SEO entity type.',
        'invalid-redirect-type' => 'Redirect type must be 301 or 302.',
    ],

];
