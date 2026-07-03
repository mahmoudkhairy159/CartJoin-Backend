# Settings Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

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

---

## Settings — Business Feature Brief

### Problem & outcome

Configuration is currently scattered: platform values in Core's `core_configs`, tenant commerce settings on the tenant row, vendor terms on the `tenant_vendors` pivot. There is no typed registry, no validation, no audit, and no feature flags. Outcome: one settings service with typed keys, per-scope storage, cache-with-invalidation, audit on every write, and feature flags evaluable per tenant.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| Platform Admin | `auth:admin-api` | Platform settings CRUD; view/override any tenant's settings; flag rollouts | Global + all tenants |
| Tenant Admin | `auth:tenant-api` | Own tenant settings read/write (whitelisted keys only) | Own tenant |
| Vendor Admin | `auth:vendor-api` | Read own `tenant_vendors` terms (commission, payout schedule) for the current workspace | Own vendor + current tenant, read-only |
| User | `auth:user-api` | None directly (storefront reads public config via Core) | — |

### User stories (MVP)

- As a **platform admin**, I want typed, validated settings with defaults, so that a typo'd key or invalid value can never reach runtime behavior.
  - Acceptance: unknown keys rejected 422; every write validates against the registry rule; encrypted keys never echo plaintext.
- As a **tenant admin**, I want to toggle `marketplace_enabled` and `guest_checkout_enabled`, so that I control my store's operating mode.
  - Acceptance: change takes effect within one request (cache invalidated synchronously); audit entry records old/new value and actor.
- As a **vendor admin**, I want to see my commission rate and payout schedule for the current tenant, so that settlement is predictable.
  - Acceptance: values come from `tenant_vendors` for `(vendor_id = mine, tenant_id = workspace)`; any other pair → **404**.

### Marketplace-specific scenarios

- **Single-seller tenant** — `marketplace_enabled = false` hides vendor onboarding UI and vendor-facing settings entirely.
- **Multi-vendor tenant** — per-vendor terms live on the pivot; tenant-level defaults (`default_commission_rate`) apply when the pivot value is null.
- **Vendor on multiple tenants** — the same vendor reads different terms per workspace; caching keys must include both tenant and vendor ids.

### Notifications & audit

Notify tenant owner on platform-admin override of their settings. Audit: every write (scope, key, old, new — redacted for encrypted), every flag flip.

### KPIs / reports

Settings drift report (tenants deviating from defaults), flag adoption per rollout.

### Risks & edge cases

Cache invalidation races on multi-instance deploys (use cache tags or versioned keys); encrypting existing plaintext rows (one-off migration with re-encryption command); feature-flag check in hot paths (must be O(1) cached, no DB hit per request).

### Open decisions

1. Migrate Core's `core_configs` into `platform_settings` or keep Core as the public-read layer and Settings as the typed write layer?
2. Secrets manager vs Laravel `encrypted` cast for gateway credentials?
3. Do feature flags support percentage rollouts in v1 or boolean only?
