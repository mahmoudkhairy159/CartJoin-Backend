# Settings Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented (2026-07-30, spec `specs/032-settings`). 34 feature tests passing.

**Namespace**: Shared `Tenant` and platform settings services
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P0 - platform and tenant configuration foundation

## Responsibility

Stores and validates platform, tenant, vendor, storefront, payment, shipping, tax, notification, localization, and feature-flag configuration. Settings are typed, validated, cached, and audited.

## Settings Scopes

| Scope | Examples |
|---|---|
| Platform | allowed locales, payment provider registry, global maintenance, limits |
| Tenant | currency, shipping origin (country → state → city), marketplace enabled, guest checkout, return policy. `timezone` and `tax_rate` are read-only derivations of the first two |
| Vendor-Tenant | commission rate, payout schedule, auto-publish rules, branch access |
| User | notification preferences, locale, marketing consent |

## Key Entities

| Model | Table | Key Fields |
|---|---|---|
| `Modules\Tenant\...\TenantSetting` | `tenant_settings` | `tenant_id` (unique), `currency_id`, `timezone` (derived), `tax_rate` (derived), `shipping_origin_country_id`, `shipping_origin_state_id`, `shipping_origin_city_id`, `allow_guest_checkout`, `vendor_marketplace_enabled`, `return_window_days`, `vendor_product_auto_publish`, `review_auto_approve`, `seo_*` — one row per tenant. **Table + model owned by `Modules/Tenant`**; Settings owns the behaviour and added the polymorphic audit columns. Full column table: `documentation/modules/tenant.md` → `tenant_settings` |
| `Modules\Settings\...\PlatformSetting` | `platform_settings` | `key` (unique), `value` (text), `type`, `is_encrypted`, `section`, `display_name` — flat key/value registry, no `tenant_id` |
| (read model only) | `tenant_vendors` (see Vendor module) | `commission_percentage`, `status`, `approved_at`. **There is no `payout_schedule` or `auto_publish_products` column** — an earlier version of this doc claimed otherwise. The payout dimension comes from `vendor_payout_accounts`; auto-publish is the tenant-level `tenant_settings.vendor_product_auto_publish` |
| `Modules\Settings\...\FeatureFlag` | `feature_flags` | `tenant_id` (nullable = platform-wide), `key`, `is_enabled` |

The set of valid keys, their types, validation rules, encryption flag and tenant-writability live in `Modules/Settings/config/settings_registry.php` — that file is the source of truth, and a write to an unregistered key is a 422.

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

## Package feature controls

In the tenant dashboard, open **System → Feature controls**. Staff with `feature-policies.manage` can set the default for a registered action, disable it for everyone in the store, or set an allow, deny or inherited choice for a vendor workspace or customer membership. Search shows tenant-local matches. Choose **Inherit** to return a vendor or customer to the store's default.

The subscription package, service status and applicable Marketplace requirements determine the maximum access. Within those limits, disabling a feature for everyone takes precedence over a subject exception. When the feature is enabled for the store, an individual choice takes precedence over its audience default. Without saved settings, included features inherit the enabled state. The API still checks role permissions, vendor approval, customer membership, resource ownership and the owning action's eligibility.

Enforcement covers tenant catalog import and spreadsheet export, review replies and product answers, new coupons, flash sales and outbound webhook subscriptions. Vendor policies cover review replies and product answers. Customer policies cover wishlist additions, stock-alert subscriptions, new review submissions, review votes and product questions. A queued catalog import checks current policy before processing and before writing rows. Imported rows and result reports remain available. Customers can view and remove existing wishlist items and stock alerts, and edit or remove reviews within the existing rules. Existing coupon use, webhook delivery and recovery, orders, invoices, payments, fulfillment, returns and refunds continue through their existing APIs.

New activations, re-enabling, and material expansion of campaigns and webhooks require the current feature grant. Existing authorized schedules, delivery, and recovery remain available, along with disabling an existing rule. Billing pauses retain catalog export when the plan, permission and tenant policy allow it.

### Tenant API

All routes below use `auth:tenant-api` and `tenantPermission:feature-policies.manage`. The tenant comes from the authenticated context.

| Method and path | Purpose |
|---|---|
| GET `/api/tenant/v1/feature-policies` | List registered features, package grant, saved defaults and effective decision |
| PUT `/api/tenant/v1/feature-policies/{feature}` | Save `master_enabled` and `default_enabled` |
| GET `/api/tenant/v1/feature-policies/{feature}/subjects?search=` | Find up to 25 local vendors or customers and show their overrides |
| PUT `/api/tenant/v1/feature-policies/{feature}/subjects/{id}` | Save an explicit `enabled` choice for a vendor ID or customer user ID |
| DELETE `/api/tenant/v1/feature-policies/{feature}/subjects/{id}` | Remove the individual override |

Foreign subject IDs return 404. Feature denials on authorized action endpoints return 403 with the feature key and reason in `data`, such as `not_included`, `master_disabled`, `default_disabled` or `override_disabled`. Defaults and overrides are persisted separately and writes record the actor, scope and old/new values through the Settings audit logger.

### Vendor and customer access

| Method and path | Scope and returned keys |
|---|---|
| GET `/api/vendor/v1/feature-access` | Authenticated vendor staff, approved active workspace and the role's reply permission. Returns `vendor.reviews.respond` and `vendor.questions.answer`. |
| GET `/api/user/v1/feature-access` | Authenticated customer in the resolved storefront. Returns `customer.wishlist.add`, `customer.stock-watch.subscribe`, `customer.reviews.create`, `customer.reviews.vote` and `customer.questions.ask`. |
| GET `/api/tenant/v1/feature-access` | Authenticated staff in their own tenant. Returns `actions` with key, availability and reason and relevant `quotas` with used, limit and remaining. Existing action permissions determine which rows are returned. |

The standard response envelope contains `data.tenant_id` and `data.features[]` with `key`, `available` and `reason`. The routes use the vendor workspace or storefront resolver and current actor identity. Responses use `Cache-Control: private, no-store`. Package or tenant settings, other actors' decisions and individual overrides are confined to their management surfaces.

Vendor review and question details show reply and answer availability while retaining existing responses. Customer account pages and product controls show the availability of saving products, stock alerts, creating reviews, voting and asking questions. Saved-item removal and alert unsubscribe remain usable. Order servicing pages and their actions keep their existing permissions. The action API checks the policy again when a change is submitted.

## API Endpoints (planned)

```
GET|PUT  /api/admin/v1/settings/platform          permission:settings.platform.manage
GET|PUT  /api/admin/v1/settings/tenants/{id}       permission:settings.tenant.manage
GET|PUT  /api/tenant/v1/settings                   tenantPermission:settings.manage (own tenant only)
GET      /api/vendor/v1/settings/tenant-context    vendorPermission:settings.show (read-only, own tenant_vendors row)
```

Tenant admins with `settings.show` can search active currency choices through
`GET /api/tenant/v1/settings/currencies`. It accepts `search` and `per_page`.
The dashboard uses the active Area country, state, and city lists for shipping
origin and saves the three selected IDs together.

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

- [x] Define typed settings registry with defaults and validation rules. — `config/settings_registry.php`
- [x] Add feature flag evaluation per tenant and actor. — `FeatureFlagService::isEnabled()`; boolean-only in v1, `$actor` accepted but unused
- [x] Add settings export/import for tenant onboarding. — `GET|POST /api/admin/v1/settings/tenants/{id}/{export,import}`, plus own-settings export on the tenant surface; import supports `source_tenant_id` to clone a template tenant
- [x] Decide encryption-at-rest mechanism for gateway credentials. — Laravel's `Crypt` via a registry-driven accessor on `PlatformSetting` (a `$casts` entry can't be conditional per row); no secrets manager

## Implementation notes (2026-07-30)

- **Cache**: `settings:platform:{key}`, `settings:platform:all`, `settings:tenant:{id}`, `settings:flag:{tenant|platform}:{key}` — 24h TTL as a safety net only; correctness comes from `Cache::forget()` after the write's transaction commits. No cache tags in v1.
- **Audit**: who-changed-it is persisted on the row via `TracksUserActionsTrait`'s polymorphic `created_by`/`updated_by`; what-changed (old → new per key, encrypted values redacted) is emitted as a structured `settings.write` log entry. Durable old/new history is deferred to `Modules/AuditLog`, at which point `SettingsAuditLogger` dispatches to it without any caller changing.
- **Provisioning**: `TenantObserver::created()` calls `TenantSettingService::provision()` with platform defaults (REQ-032-003). `php artisan settings:backfill-tenant-settings` covers tenants that predate the module (idempotent).
- **Derived keys**: `timezone` and `tax_rate` are deliberately ABSENT from the registry, so a PUT naming either one fails 422 as an unknown key on both the Admin and the Tenant surface. `timezone` follows `countries.timezone` of `shipping_origin_country_id` (`TenantSettingObserver`); `tax_rate` mirrors the tenant's active `taxes.rate` (`Modules\Tax`'s `TaxObserver`). Both are still READ back — the resources add them explicitly, flagged `writable: false` on the tenant surface.
- **Shipping origin**: `shipping_origin_country_id`, `shipping_origin_state_id` and `shipping_origin_city_id` are validated as a UNIT by `ValidatesShippingOrigin` (shared by both update requests). Sending any one of the three requires all three; the state must belong to the country and the city must belong to the state (and the same country). Clearing the origin means sending all three as `null`. Validating the trio together is what makes a partial write incapable of leaving an inconsistent chain in the row.
- **Export/import**: the payload is built by iterating the REGISTRY, not the row, so identity (`id`, `tenant_id`), audit columns and the unregistered derived/module-owned columns (`timezone`, `tax_rate`, `review_auto_approve`, `seo_*`) are structurally incapable of travelling between tenants. Served synchronously rather than through a queued Job — the project's "exports go to a queue" rule targets bulk row exports (Tenant's `TenantsExport`/`ImportTenantsJob`); this is one row of scalars as JSON, with no file to build. Import is Admin-only and reuses `update()`, so transaction, cache invalidation, audit entry and registry filtering are identical to a normal write.
- **Booleans**: registered as `boolean` (accepting `true`/`false` and `1`/`0`) and normalised to `'1'`/`'0'` on the way to storage via `ConfigValueType::normalizeForStorage()`. The normalisation is not cosmetic — `(string) false` is the empty string in PHP, which reads back as `true` through `(bool) (int)`.
- **Open decision #1 resolved**: Core's `core_configs` was NOT migrated. Core stays the public-read layer for its own keys; `PlatformSetting` holds tenant-provisioning defaults, the payment-provider registry and platform limits. The registry file carries an explicit rule against redeclaring a Core-owned key (platform branding, terms, customer authentication, and mobile release metadata).

## Implementation notes (2026-08-30) — shared registry primitives

The key SPACES stay separate (open decision #1 above is unchanged: no key is
declared in both registries). What was deduplicated is the MECHANISM. Settings
no longer ships its own copy of it — the primitives live in Core and Settings
consumes them, which is the allowed dependency direction (Settings already
depended on Core for `TracksUserActionsTrait`).

| Was, in Settings | Is now | Notes |
|---|---|---|
| `Modules\Settings\App\Enums\SettingType` | **deleted** → `Modules\Core\App\Enums\ConfigValueType` | Same three cases plus Core's `file`. `cast()` and `normalizeForStorage()` behave exactly as before for every Settings caller |
| `SettingsRegistry`'s own `config()` lookups | delegate to `Modules\Core\App\Support\ConfigRegistry` | `SettingsRegistry` still exists and is still the class Settings code calls; it is now a scope-aware facade (`SettingsRegistry::path($scope)` → `settings_registry.{scope}`) and keeps everything genuinely module-specific: `isEncrypted()`, `tenantWritableKeys()`, `isTenantWritable()`, `featureFlagDefault()`, `tenantProvisioningDefaults()` |
| The rules-from-registry + unknown-key block, copied into 3 Form Requests | `Modules\Core\App\Http\Requests\Concerns\ValidatesRegistryPayload` | Each request now declares `registryPath()`, its unknown-key message, and (optionally) `registryEmptyPayloadMessage()` / `registryIgnoredKeys()`. The tenant surface's `tenant_writable` refusal hooks in via `isRegistryKeyWritable()` + `validateRegistryKey()` |
| `PlatformSettingService::typeOf()` | **removed** | Unused, and a third way to ask `SettingsRegistry::type()` |

No request or response contract changed on any Settings surface, and no
validation outcome changed. `SettingSection` stays in Settings — its values
(`tenant_defaults`, `payments`, `limits`) are disjoint from Core's sections, so
there was nothing to merge.

## Platform settings and runtime behavior

- Vendor approval counts approved links per tenant. Product activation counts
  active products per vendor within that tenant. Zero means unlimited. Lowering
  either cap leaves existing records active and blocks new activations until
  there is room. The default commission percentage remains a fallback.
- The payment provider allowlist accepts `cod`, `bank_transfer`, and `paymob`.
  A blank list leaves tenant-configured methods available. A nonblank list
  restricts method discovery and new payment attempts. Review any existing
  nonblank value before rollout, since unmatched provider names cannot be used.
  Existing attempts, refunds, and webhook verification continue to use the
  tenant gateway. The legacy platform secret is encrypted and masked.
- Tenant defaults are copied when the tenant settings row is first provisioned.
  Return eligibility reads the tenant's return window. The currency default must
  reference an existing currency when saved. New carts still resolve currency
  from cart configuration. Guest checkout requires authentication today, and
  marketplace access and vendor publication do not read their respective switches.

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

### Open decisions — all resolved 2026-07-30

1. ~~Migrate Core's `core_configs` into `platform_settings`?~~ → **No.** Core remains the public-read layer for its existing keys; `PlatformSetting` is a separate registry for Settings-owned keys.
2. ~~Secrets manager vs Laravel `encrypted` cast?~~ → **Laravel's `Crypt`**, applied per-key through an accessor (a `$casts` entry is per-model and cannot be conditional). No new infrastructure.
3. ~~Percentage rollouts in v1?~~ → **Boolean only.** A `rollout_percentage` column can be added later without changing `is_enabled`'s semantics.

## Tenancy Ownership (Feature 077)

Feature flags and platform settings remain `T?`: a nullable tenant means a platform default and therefore these models never receive the tenancy trait.

## Store/Marketplace roadmap integration — 18 November 2026

The canonical commerce policy and versioned subscription entitlements now apply to new sales and capacity writes. Existing servicing and tenant-private records remain available under their existing permissions. See [Subscription and onboarding](subscription.md) for the implemented state machine, quota counts, exception recovery and test-only provider boundary.
