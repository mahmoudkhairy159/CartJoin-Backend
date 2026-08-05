<?php

declare(strict_types=1);

use Modules\Settings\App\Enums\SettingSection;
use Modules\Settings\App\Enums\SettingType;

/**
 * The typed settings registry (REQ-032-001).
 *
 * Merged into the global `settings_registry` config key by
 * SettingsServiceProvider::registerConfig(). This file is the ONLY source of
 * truth for which setting keys exist, what type each holds, how it validates,
 * and (for platform keys) whether it is stored encrypted. A write whose key is
 * absent from this file is rejected 422 — there is no free-form key/value path.
 *
 * Shape mirrors Modules/Core/config/core_config.php (key/type/value/validation/
 * section/display_name) deliberately — Convention Over Invention, per
 * specs/032-settings research.md. `is_encrypted` is the one addition.
 *
 * SCOPE OWNERSHIP — read before adding a key:
 *   - `platform` keys live in the `platform_settings` table and are owned by
 *     this module. They must NOT duplicate a key already owned by Core's
 *     `core_config` (logo, contact info, terms, mobile app config,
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
            'type' => SettingType::NUMBER->value,
            'value' => null,
            'validation' => ['nullable', 'integer', 'min:1'],
            'section' => SettingSection::TENANT_DEFAULTS->value,
            'display_name' => 'Default Currency (tenant provisioning)',
            'is_encrypted' => false,
        ],

        'default_timezone' => [
            'key' => 'default_timezone',
            'type' => SettingType::STRING->value,
            'value' => 'UTC',
            'validation' => ['required', 'string', 'timezone'],
            'section' => SettingSection::TENANT_DEFAULTS->value,
            'display_name' => 'Default Timezone (tenant provisioning)',
            'is_encrypted' => false,
        ],

        'default_tax_mode' => [
            'key' => 'default_tax_mode',
            'type' => SettingType::STRING->value,
            'value' => 'none',
            'validation' => ['required', 'string', 'in:inclusive,exclusive,none'],
            'section' => SettingSection::TENANT_DEFAULTS->value,
            'display_name' => 'Default Tax Mode (tenant provisioning)',
            'is_encrypted' => false,
        ],

        'default_tax_percentage' => [
            'key' => 'default_tax_percentage',
            'type' => SettingType::NUMBER->value,
            'value' => '0',
            'validation' => ['required', 'numeric', 'min:0', 'max:100'],
            'section' => SettingSection::TENANT_DEFAULTS->value,
            'display_name' => 'Default Tax Percentage (tenant provisioning)',
            'is_encrypted' => false,
        ],

        'default_allow_guest_checkout' => [
            'key' => 'default_allow_guest_checkout',
            'type' => SettingType::BOOLEAN->value,
            'value' => '1',
            'validation' => ['required', 'boolean'],
            'section' => SettingSection::TENANT_DEFAULTS->value,
            'display_name' => 'Default Guest Checkout Enabled (tenant provisioning)',
            'is_encrypted' => false,
        ],

        'default_marketplace_mode' => [
            'key' => 'default_marketplace_mode',
            'type' => SettingType::STRING->value,
            'value' => 'multi_vendor',
            'validation' => ['required', 'string', 'in:single_vendor,multi_vendor'],
            'section' => SettingSection::TENANT_DEFAULTS->value,
            'display_name' => 'Default Marketplace Mode (tenant provisioning)',
            'is_encrypted' => false,
        ],

        'default_vendor_marketplace_enabled' => [
            'key' => 'default_vendor_marketplace_enabled',
            'type' => SettingType::BOOLEAN->value,
            'value' => '1',
            'validation' => ['required', 'boolean'],
            'section' => SettingSection::TENANT_DEFAULTS->value,
            'display_name' => 'Default Vendor Marketplace Enabled (tenant provisioning)',
            'is_encrypted' => false,
        ],

        'default_low_stock_threshold' => [
            'key' => 'default_low_stock_threshold',
            'type' => SettingType::NUMBER->value,
            'value' => '5',
            'validation' => ['required', 'integer', 'min:0'],
            'section' => SettingSection::TENANT_DEFAULTS->value,
            'display_name' => 'Default Low Stock Threshold (tenant provisioning)',
            'is_encrypted' => false,
        ],

        'default_return_window_days' => [
            'key' => 'default_return_window_days',
            'type' => SettingType::NUMBER->value,
            'value' => '14',
            'validation' => ['required', 'integer', 'min:0'],
            'section' => SettingSection::TENANT_DEFAULTS->value,
            'display_name' => 'Default Return Window (days, tenant provisioning)',
            'is_encrypted' => false,
        ],

        'default_vendor_product_auto_publish' => [
            'key' => 'default_vendor_product_auto_publish',
            'type' => SettingType::BOOLEAN->value,
            'value' => '0',
            'validation' => ['required', 'boolean'],
            'section' => SettingSection::TENANT_DEFAULTS->value,
            'display_name' => 'Default Vendor Product Auto-Publish (tenant provisioning)',
            'is_encrypted' => false,
        ],

        'payment_providers_enabled' => [
            'key' => 'payment_providers_enabled',
            'type' => SettingType::STRING->value,
            'value' => '',
            'validation' => ['nullable', 'string', 'max:1000'],
            'section' => SettingSection::PAYMENTS->value,
            'display_name' => 'Enabled Payment Providers (comma-separated registry)',
            'is_encrypted' => false,
        ],

        'payment_provider_shared_secret' => [
            'key' => 'payment_provider_shared_secret',
            'type' => SettingType::STRING->value,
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
            'type' => SettingType::NUMBER->value,
            'value' => '0',
            'validation' => ['required', 'integer', 'min:0'],
            'section' => SettingSection::LIMITS->value,
            'display_name' => 'Max Vendors Per Tenant (0 = unlimited)',
            'is_encrypted' => false,
        ],

        'max_products_per_vendor' => [
            'key' => 'max_products_per_vendor',
            'type' => SettingType::NUMBER->value,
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
            'type' => SettingType::NUMBER->value,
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
    | Admin may write every key here via the admin surface. `logo`/`favicon`
    | are intentionally absent — they are file uploads handled by the Tenant
    | module's own upload pipeline, not typed scalar settings.
    */
    'tenant' => [

        'currency_id' => [
            'key' => 'currency_id',
            'type' => SettingType::NUMBER->value,
            'validation' => ['nullable', 'integer', 'exists:currencies,id'],
            'display_name' => 'Currency',
            'tenant_writable' => true,
        ],

        'timezone' => [
            'key' => 'timezone',
            'type' => SettingType::STRING->value,
            'validation' => ['sometimes', 'string', 'timezone'],
            'display_name' => 'Timezone',
            'tenant_writable' => true,
        ],

        'tax_mode' => [
            'key' => 'tax_mode',
            'type' => SettingType::STRING->value,
            'validation' => ['sometimes', 'string', 'in:inclusive,exclusive,none'],
            'display_name' => 'Tax Mode',
            'tenant_writable' => true,
        ],

        'tax_percentage' => [
            'key' => 'tax_percentage',
            'type' => SettingType::NUMBER->value,
            'validation' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'display_name' => 'Tax Percentage',
            'tenant_writable' => true,
        ],

        'shipping_origin_country_id' => [
            'key' => 'shipping_origin_country_id',
            'type' => SettingType::NUMBER->value,
            'validation' => ['nullable', 'integer', 'exists:countries,id'],
            'display_name' => 'Shipping Origin Country',
            'tenant_writable' => true,
        ],

        'shipping_origin_city_id' => [
            'key' => 'shipping_origin_city_id',
            'type' => SettingType::NUMBER->value,
            'validation' => ['nullable', 'integer', 'exists:cities,id'],
            'display_name' => 'Shipping Origin City',
            'tenant_writable' => true,
        ],

        'allow_guest_checkout' => [
            'key' => 'allow_guest_checkout',
            'type' => SettingType::BOOLEAN->value,
            'validation' => ['sometimes', 'boolean'],
            'display_name' => 'Allow Guest Checkout',
            'tenant_writable' => true,
        ],

        'marketplace_mode' => [
            'key' => 'marketplace_mode',
            'type' => SettingType::STRING->value,
            'validation' => ['sometimes', 'string', 'in:single_vendor,multi_vendor'],
            'display_name' => 'Marketplace Mode',
            'tenant_writable' => true,
        ],

        'vendor_marketplace_enabled' => [
            'key' => 'vendor_marketplace_enabled',
            'type' => SettingType::BOOLEAN->value,
            'validation' => ['sometimes', 'boolean'],
            'display_name' => 'Vendor Marketplace Enabled',
            'tenant_writable' => true,
        ],

        'low_stock_threshold' => [
            'key' => 'low_stock_threshold',
            'type' => SettingType::NUMBER->value,
            'validation' => ['sometimes', 'integer', 'min:0'],
            'display_name' => 'Low Stock Threshold',
            'tenant_writable' => true,
        ],

        'return_window_days' => [
            'key' => 'return_window_days',
            'type' => SettingType::NUMBER->value,
            'validation' => ['sometimes', 'integer', 'min:0'],
            'display_name' => 'Return Window (days)',
            'tenant_writable' => true,
        ],

        // Commercial terms — platform-admin only. A tenant admin must not be
        // able to flip auto-publish or repoint the gateway for their own store.
        'payment_gateway' => [
            'key' => 'payment_gateway',
            'type' => SettingType::STRING->value,
            'validation' => ['nullable', 'string', 'max:255'],
            'display_name' => 'Payment Gateway',
            'tenant_writable' => false,
        ],

        'vendor_product_auto_publish' => [
            'key' => 'vendor_product_auto_publish',
            'type' => SettingType::BOOLEAN->value,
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
