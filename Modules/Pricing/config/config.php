<?php

declare(strict_types=1);

return [
    'name' => 'Pricing',
    'vendor_tier_tenants' => env('PRICING_VENDOR_TIER_TENANTS', ''),

    /*
    |--------------------------------------------------------------------------
    | Tenant tax mode default
    |--------------------------------------------------------------------------
    | Resolved at TaxStage (stage 6). 'exclusive' = tax added on top of gross;
    | 'inclusive' = gross already includes tax (solved backwards to net).
    | Per-tenant overrides will replace this once the tenants table gains a
    | tax_mode column.
    */
    'tenant_tax_mode' => env('PRICING_TENANT_TAX_MODE', 'exclusive'),

    /*
    |--------------------------------------------------------------------------
    | Display quote cache TTL (seconds)
    |--------------------------------------------------------------------------
    | forDisplay is cached per tenant/currency/segment/qty. forCart is NEVER
    | cached. See research.md R5.
    */
    'display_cache_ttl' => env('PRICING_DISPLAY_CACHE_TTL', 300),

    /*
    |--------------------------------------------------------------------------
    | Default currency
    |--------------------------------------------------------------------------
    | Tenant base currency for MVP (multi-currency conversion is spec 015).
    */
    'default_currency' => env('PRICING_DEFAULT_CURRENCY', 'USD'),
];
