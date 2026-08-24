<?php

declare(strict_types=1);

return [
    'name' => 'Commission',

    /*
    |--------------------------------------------------------------------------
    | Commission base / rounding policy
    |--------------------------------------------------------------------------
    | These defaults follow prompt.md's documented initial business defaults.
    | They are intentionally behind configuration so they can be changed
    | without rewriting the commission domain (see CommissionPolicy).
    */
    'base' => [
        // Whether shipping allocations are added to the commission base.
        'include_shipping' => false,
        // exclusive: line_net = line_total - tax. inclusive: tax is in the base.
        // inherit: follows the platform tax mode, config('pricing.tenant_tax_mode').
        'tax_treatment' => 'exclusive',
    ],

    'rounding' => [
        // bcmath scale for stored money (matches every other money column).
        'scale' => 2,
        // half_up rounding policy.
        'mode' => 'half_up',
    ],

    // A fixed commission may never exceed the non-negative commission base.
    'fixed_cap_at_base' => true,

    /*
    |--------------------------------------------------------------------------
    | Last-resort fallbacks
    |--------------------------------------------------------------------------
    | Used only when no tenant-wide rule, vendor contract, or platform
    | setting (default_commission_percentage) resolves a rate. The platform
    | setting is authoritative; this exists so a fresh install degrades
    | rather than throwing.
    */
    'default_percentage_fallback' => '0.00',
];
