<?php

declare(strict_types=1);

return [

    'name' => 'Seo',

    /*
    |--------------------------------------------------------------------------
    | Storefront base URL
    |--------------------------------------------------------------------------
    | Best-effort base URL used when composing absolute sitemap entry URLs.
    | There is no `tenants.domain` column today; the tenant code is attached
    | as a subdomain against this base. The storefront layer (073) owns the
    | real routing/base domain. Defaults to `app.url`.
    */

    'storefront_base_url' => env('SEO_STOREFRONT_BASE_URL', config('app.url')),

    // Use the same private shared disk on the queue worker and public API.
    'sitemap_disk' => env('SEO_SITEMAP_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Fallback currency
    |--------------------------------------------------------------------------
    | ISO 4217 code used in JSON-LD `offers.priceCurrency` when the tenant has
    | no currency configured.
    */

    'default_currency' => env('SEO_DEFAULT_CURRENCY', 'USD'),

];
