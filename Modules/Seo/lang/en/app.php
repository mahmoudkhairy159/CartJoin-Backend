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
        'page-retired' => 'This page has been retired.',
        'sitemap-not-generated' => 'Sitemap has not been generated yet.',
        'tenant-not-resolved' => 'Store could not be resolved.',
    ],

    // -----------------------------------------------------------------
    // Validation errors
    // -----------------------------------------------------------------

    'robots' => [
        'invalid' => 'Fix the robots.txt rules before saving.',
        'syntax' => 'Line :line must contain a directive and a colon.',
        'agent' => 'Line :line must name a crawler or use *.',
        'rule' => 'Line :line must follow a User-agent and use a path starting with /.',
        'noindex-blocked' => 'Line :line can prevent crawlers from seeing noindex on covered pages.',
        'sitemap' => 'Line :line must use an absolute HTTP or HTTPS sitemap URL.',
        'unsupported' => 'Line :line uses :directive, which some search engines may ignore.',
    ],

    'errors' => [
        'invalid-redirect-product' => 'Select a product belonging to this store.',
        'invalid-redirect-row' => 'Each row must contain a source, destination, 301 or 302 status, and an active value of 1 or 0.',
        'invalid-redirect-csv' => 'Use the export column names and include at most 100 data rows.',
        'invalid-redirect-source' => 'Enter a valid storefront path that is not reserved.',
        'invalid-redirect-target' => 'Enter a valid storefront path or an absolute HTTP(S) URL within the allowed length.',
        'not-found' => 'SEO resource not found.',
        'loop-detected' => 'This redirect would create a loop.',
        'duplicate-from-path' => 'A redirect from this path already exists.',
        'invalid-entity-type' => 'Unsupported SEO entity type.',
        'invalid-locale' => 'Choose English or Arabic.',
        'invalid-canonical' => 'Enter a storefront path or a URL on the primary storefront domain.',
        'invalid-og-image' => 'Enter a public image URL or an image path belonging to this storefront.',
        'invalid-redirect-type' => 'Redirect type must be 301 or 302.',
    ],

];
