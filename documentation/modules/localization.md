# Localization Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Localization`
**Guards**: `auth:admin`, `auth:tenant-admin`, public
**Route files**: `tenant-api.php`, `public-api.php`, `admin-api.php`
**Priority**: P1 - multi-locale tenant storefronts

## Responsibility

Controls tenant-supported locales, translations, RTL settings, localized slugs, currency display labels, notification templates, CMS translations, and import/export language behavior.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Locale` | `locales` | `code`, `name`, `direction`, `status` |
| `TenantLocale` | `tenant_locales` | `tenant_id`, `locale`, `is_default`, `status` |
| `TranslationKey` | `translation_keys` | `tenant_id`, `group`, `key`, `fallback_value` |
| `TranslationValue` | `translation_values` | `tenant_id`, `translation_key_id`, `locale`, `value` |

## Rules

- Each tenant has exactly one default locale.
- Public storefront routes resolve locale from URL, header, cookie, then tenant default.
- Translated slugs remain unique per tenant and locale.
- Missing translations fall back to tenant default locale, then platform default.

## TODOs

- [ ] Add locale-aware route generation and slug resolution.
- [ ] Add translation completeness reports.
- [ ] Add RTL storefront and email template checks.
