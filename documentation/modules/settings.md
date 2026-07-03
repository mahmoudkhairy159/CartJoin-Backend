# Settings Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: Shared `Tenant` and platform settings services
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`
**Priority**: P0 - platform and tenant configuration foundation

## Responsibility

Stores and validates platform, tenant, vendor, storefront, payment, shipping, tax, notification, localization, and feature-flag configuration. Settings are typed, validated, cached, and audited.

## Settings Scopes

| Scope | Examples |
|---|---|
| Platform | allowed locales, payment provider registry, global maintenance, limits |
| Tenant | currency, timezone, tax mode, marketplace enabled, guest checkout, return policy |
| Vendor-Tenant | commission rate, payout schedule, auto-publish rules, branch access |
| User | notification preferences, locale, marketing consent |

## Key Entities

| Model | Table | Key Fields |
|---|---|---|
| `TenantSetting` | `tenant_settings` | `tenant_id` (unique), `currency_id`, `timezone`, `tax_mode`, `marketplace_enabled`, `guest_checkout_enabled`, `return_window_days` — one row per tenant |
| `PlatformSetting` | `platform_settings` | `key` (unique), `value` (JSON), `type`, `is_encrypted` — flat key/value registry, no `tenant_id` |
| `TenantVendorSetting` | part of `tenant_vendors` (see Vendor module) | `commission_rate`, `payout_schedule`, `auto_publish_products` — scoped per vendor-tenant pair, not a separate table |
| `FeatureFlag` | `feature_flags` | `tenant_id` (nullable = platform-wide), `key`, `is_enabled` |

## Key Workflows

1. **Read** — `SettingsService::get(string $key, ?int $tenantId = null)` checks
   cache first (`settings:{scope}:{tenant_id?}:{key}`), then DB, then falls
   back to a typed default from the registry.
2. **Write** — validated through a per-key rule in the settings registry
   (type + allowed values), persisted transactionally, cache key invalidated,
   and an `AuditLog` entry written with old/new value (redacted if
   `is_encrypted`).
3. **Tenant onboarding** — new tenant gets a `TenantSetting` row seeded with
   platform defaults at provisioning time (see Tenant module).
4. **Feature flag evaluation** — `FeatureFlagService::isEnabled(key, tenantId, actor)`
   checks tenant-specific override first, then platform-wide default.

## API Endpoints (planned)

```
GET|PUT  /api/admin/v1/settings/platform          permission:settings.platform.manage
GET|PUT  /api/admin/v1/settings/tenants/{id}       permission:settings.tenant.manage
GET|PUT  /api/tenant/v1/settings                   tenantPermission:settings.manage (own tenant only)
GET      /api/vendor/v1/settings/tenant-context    vendorPermission:settings.show (read-only, own tenant_vendors row)
```

## Rules

- Settings that affect tenant-owned behavior include `tenant_id` or validated vendor-tenant relationship.
- Sensitive settings such as gateway credentials and payout references are encrypted (`is_encrypted = true`) and never returned in plaintext to non-admin surfaces.
- Runtime settings are cached with explicit invalidation on update — no TTL-only expiry for correctness-critical settings (currency, tax mode, marketplace toggle).
- Every setting write is audit logged with old and new values when safe to record (encrypted values are redacted in the audit entry).
- Unknown setting keys are rejected at the validation layer — no free-form key/value writes outside the typed registry.
- Vendor admins can only **read** the `tenant_vendors` settings relevant to them; only tenant/platform admins can write commission/payout terms.

## Dependencies

`Tenant`, `Vendor`, `Currency`, `Tax`, `AuditLog`, `Core`.

## TODOs

- [ ] Define typed settings registry with defaults and validation rules.
- [ ] Add feature flag evaluation per tenant and actor.
- [ ] Add settings export/import for tenant onboarding.
- [ ] Decide encryption-at-rest mechanism for gateway credentials (Laravel `encrypted` cast vs. secrets manager).
