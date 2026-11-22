<?php

declare(strict_types=1);

use Modules\Core\App\Enums\ConfigValueType;
use Modules\Settings\App\Enums\SettingSection;

/**
 * The typed settings registry (REQ-032-001).
 *
 * Merged into the global `settings_registry` config key by
 * SettingsServiceProvider::registerConfig(). This file is the ONLY source of
 * truth for which setting keys exist, what type each holds, how it validates,
 * and (for platform keys) whether it is stored encrypted. A write whose key is
 * absent from this file is rejected 422 — there is no free-form key/value path.
 *
 * Shape is IDENTICAL to Modules/Core/config/core_config.php
 * (key/type/value/validation/section/display_name) — `is_encrypted` is the one
 * addition. That is not a coincidence to be maintained by hand: both files are
 * read through Modules\Core\App\Support\ConfigRegistry and both declare `type`
 * with Modules\Core\App\Enums\ConfigValueType, so the two registries share one
 * accessor, one type vocabulary and one casting implementation.
 *
 * SCOPE OWNERSHIP — read before adding a key:
 *   - `platform` keys live in the `platform_settings` table and are owned by
 *     this module. They must NOT duplicate a key already owned by Core's
 *     `core_config` (contact info, terms, mobile app config,
 *     maintenance_mode, ...). Core remains the public-read layer for those;
 *     see spec 032 Clarification on Open Decision #1.
 *   - `tenant` keys map 1:1 onto COLUMNS of the pre-existing `tenant_settings`
 *     table (owned by Modules/Tenant). Adding a key here without the matching
 *     column will fail at write time.
 *   - `feature_flags` keys are the closed set of boolean flags evaluable via
 *     FeatureFlagService.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Platform scope — `platform_settings` table
    |--------------------------------------------------------------------------
    |
    | The `default_*` keys are the platform-wide defaults used to seed a new
    | tenant's `tenant_settings` row at provisioning time (REQ-032-003). Each
    | one maps to the `tenant` registry key of the same name minus the
    | `default_` prefix.
    */
    'platform' => [

        'default_currency_id' => [
            'key' => 'default_currency_id',
            'type' => ConfigValueType::NUMBER->value,
            'value' => null,
            'validation' => ['nullable', 'integer', 'min:1', 'exists:currencies,id'],
            'section' => SettingSection::TENANT_DEFAULTS->value,
            'display_name' => 'Default Currency (tenant provisioning)',
            'is_encrypted' => false,
        ],

        // NOTE: there is deliberately no `default_timezone` or
        // `default_tax_rate` here. Both tenant columns are DERIVED (from the
        // shipping-origin country and from the tenant's active `taxes` row
        // respectively), so a provisioning default would be overwritten by
        // the first observer run — the column defaults in the migration are
        // the only starting values they need.

        'default_allow_guest_checkout' => [
            'key' => 'default_allow_guest_checkout',
            'type' => ConfigValueType::BOOLEAN->value,
            'value' => '1',
            'validation' => ['required', 'boolean'],
            'section' => SettingSection::TENANT_DEFAULTS->value,
            'display_name' => 'Default Guest Checkout Enabled (tenant provisioning)',
            'is_encrypted' => false,
        ],

        'default_vendor_marketplace_enabled' => [
            'key' => 'default_vendor_marketplace_enabled',
            'type' => ConfigValueType::BOOLEAN->value,
            'value' => '1',
            'validation' => ['required', 'boolean'],
            'section' => SettingSection::TENANT_DEFAULTS->value,
            'display_name' => 'Default Vendor Marketplace Enabled (tenant provisioning)',
            'is_encrypted' => false,
        ],

        'default_return_window_days' => [
            'key' => 'default_return_window_days',
            'type' => ConfigValueType::NUMBER->value,
            'value' => '14',
            'validation' => ['required', 'integer', 'min:0'],
            'section' => SettingSection::TENANT_DEFAULTS->value,
            'display_name' => 'Default Return Window (days, tenant provisioning)',
            'is_encrypted' => false,
        ],

        'default_vendor_product_auto_publish' => [
            'key' => 'default_vendor_product_auto_publish',
            'type' => ConfigValueType::BOOLEAN->value,
            'value' => '0',
            'validation' => ['required', 'boolean'],
            'section' => SettingSection::TENANT_DEFAULTS->value,
            'display_name' => 'Default Vendor Product Auto-Publish (tenant provisioning)',
            'is_encrypted' => false,
        ],

        'payment_providers_enabled' => [
            'key' => 'payment_providers_enabled',
            'type' => ConfigValueType::STRING->value,
            'value' => '',
            'validation' => ['nullable', 'string', 'max:1000'],
            'section' => SettingSection::PAYMENTS->value,
            'display_name' => 'Enabled Payment Providers (comma-separated registry)',
            'is_encrypted' => false,
        ],

        'payment_provider_shared_secret' => [
            'key' => 'payment_provider_shared_secret',
            'type' => ConfigValueType::STRING->value,
            'value' => '',
            'validation' => ['nullable', 'string', 'max:500'],
            'section' => SettingSection::PAYMENTS->value,
            'display_name' => 'Payment Provider Shared Secret',
            // REQ-032-008: stored encrypted at rest, never echoed in plaintext
            // on any surface (masked in every API Resource, including Admin).
            'is_encrypted' => true,
        ],

        'max_vendors_per_tenant' => [
            'key' => 'max_vendors_per_tenant',
            'type' => ConfigValueType::NUMBER->value,
            'value' => '0',
            'validation' => ['required', 'integer', 'min:0'],
            'section' => SettingSection::LIMITS->value,
            'display_name' => 'Max Vendors Per Tenant (0 = unlimited)',
            'is_encrypted' => false,
        ],

        'max_products_per_vendor' => [
            'key' => 'max_products_per_vendor',
            'type' => ConfigValueType::NUMBER->value,
            'value' => '0',
            'validation' => ['required', 'integer', 'min:0'],
            'section' => SettingSection::LIMITS->value,
            'display_name' => 'Max Products Per Vendor (0 = unlimited)',
            'is_encrypted' => false,
        ],

        // Commission module (specs/057). Platform-wide fallback rate used by
        // CommissionRuleResolver when no tenant rule and no vendor contract
        // resolve. Read via PlatformSettingServiceInterface::get().
        'default_commission_percentage' => [
            'key' => 'default_commission_percentage',
            'type' => ConfigValueType::NUMBER->value,
            'value' => '0',
            'validation' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'section' => SettingSection::LIMITS->value,
            'display_name' => 'Default Marketplace Commission (%)',
            'is_encrypted' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Tenant scope — COLUMNS of the existing `tenant_settings` table
    |--------------------------------------------------------------------------
    |
    | `tenant_writable` gates the tenant-api surface: a Tenant Admin may only
    | write keys flagged true (REQ-032-002 "whitelisted keys only"). A Platform
    | Admin may write every key here via the admin surface.
    |
    | DERIVED COLUMNS ARE INTENTIONALLY ABSENT. `timezone` (from the shipping
    | origin country) and `tax_rate` (from the tenant's active `taxes` row) are
    | maintained by observers, so they are not registered — a PUT naming them
    | fails 422 as an unknown key instead of writing a value the next observer
    | run would revert. They are still READ back on every settings response,
    | added explicitly by the resources. `review_auto_approve` and the `seo_*`
    | columns are likewise unregistered: they are owned by the Review and Seo
    | modules' own endpoints.
    */
    'tenant' => [

        'default_locale' => [
            'key' => 'default_locale',
            'type' => ConfigValueType::STRING->value,
            'validation' => ['nullable', 'in:en,ar'],
            'display_name' => 'Default storefront language',
            'tenant_writable' => true,
        ],

        'currency_id' => [
            'key' => 'currency_id',
            'type' => ConfigValueType::NUMBER->value,
            'validation' => ['nullable', 'integer', 'exists:currencies,id'],
            'display_name' => 'Currency',
            'tenant_writable' => true,
        ],

        // The shipping-origin trio is validated as a UNIT by both update
        // requests (see ValidatesShippingOrigin): state must belong to the
        // country and city must belong to the state, so partial writes that
        // would leave an inconsistent chain are rejected.
        'shipping_origin_country_id' => [
            'key' => 'shipping_origin_country_id',
            'type' => ConfigValueType::NUMBER->value,
            'validation' => ['nullable', 'integer', 'exists:countries,id'],
            'display_name' => 'Shipping Origin Country',
            'tenant_writable' => true,
        ],

        'shipping_origin_state_id' => [
            'key' => 'shipping_origin_state_id',
            'type' => ConfigValueType::NUMBER->value,
            'validation' => ['nullable', 'integer', 'exists:states,id'],
            'display_name' => 'Shipping Origin State',
            'tenant_writable' => true,
        ],

        'shipping_origin_city_id' => [
            'key' => 'shipping_origin_city_id',
            'type' => ConfigValueType::NUMBER->value,
            'validation' => ['nullable', 'integer', 'exists:cities,id'],
            'display_name' => 'Shipping Origin City',
            'tenant_writable' => true,
        ],

        'wallet_spend_limit_percent' => [
            'key' => 'wallet_spend_limit_percent',
            'type' => ConfigValueType::NUMBER->value,
            'validation' => ['sometimes', 'required', 'integer', 'between:0,100'],
            'display_name' => 'Maximum Wallet Share of Checkout (%)',
            'tenant_writable' => true,
        ],

        'allow_guest_checkout' => [
            'key' => 'allow_guest_checkout',
            'type' => ConfigValueType::BOOLEAN->value,
            'validation' => ['sometimes', 'boolean'],
            'display_name' => 'Allow Guest Checkout',
            'tenant_writable' => true,
        ],

        'vendor_marketplace_enabled' => [
            'key' => 'vendor_marketplace_enabled',
            'type' => ConfigValueType::BOOLEAN->value,
            'validation' => ['sometimes', 'boolean'],
            'display_name' => 'Vendor Marketplace Enabled',
            'tenant_writable' => true,
        ],

        'return_window_days' => [
            'key' => 'return_window_days',
            'type' => ConfigValueType::NUMBER->value,
            'validation' => ['sometimes', 'integer', 'min:0'],
            'display_name' => 'Return Window (days)',
            'tenant_writable' => true,
        ],

        // BE-4: payout hold window in days. Unset falls back to the tenant's
        // return window, then to 14 — the fallback is resolved at settlement
        // time (SettlementPayout hold policy), never baked into the column,
        // so return-window changes keep flowing through.
        'payout_hold_days' => [
            'key' => 'payout_hold_days',
            'type' => ConfigValueType::NUMBER->value,
            'validation' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'display_name' => 'Payout Hold (days)',
            'tenant_writable' => true,
        ],

        // Commercial terms — platform-admin only. A tenant admin must not be
        // able to flip auto-publish for their own store.
        'vendor_product_auto_publish' => [
            'key' => 'vendor_product_auto_publish',
            'type' => ConfigValueType::BOOLEAN->value,
            'validation' => ['sometimes', 'boolean'],
            'display_name' => 'Vendor Product Auto-Publish',
            'tenant_writable' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Feature flags — `feature_flags` table
    |--------------------------------------------------------------------------
    |
    | Boolean only in v1 (spec 032 Clarification, Open Decision #3). `default`
    | is the value FeatureFlagService returns when neither a tenant-specific
    | override nor a platform-wide row exists.
    */
    'feature_flags' => [

        'vendor_self_onboarding' => [
            'key' => 'vendor_self_onboarding',
            'default' => false,
            'display_name' => 'Vendor Self-Onboarding',
        ],

        'guest_wishlist' => [
            'key' => 'guest_wishlist',
            'default' => false,
            'display_name' => 'Guest Wishlist',
        ],

        'product_reviews' => [
            'key' => 'product_reviews',
            'default' => true,
            'display_name' => 'Product Reviews',
        ],

        'loyalty_program' => [
            'key' => 'loyalty_program',
            'default' => false,
            'display_name' => 'Loyalty Program',
        ],

    ],

];
