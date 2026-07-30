# Settings Module — Implementation Spec

> **Status**: Implemented (2026-07-30) — see "Implementation Corrections" in Clarifications for the four places this spec's premises did not match the codebase and what was built instead.
> **Spec Type**: IMPLEMENT
> **Phase**: Foundation (Tier 2, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 032
> **Module**: `Modules/Settings/`

## Overview

`Settings` provides a single, typed configuration registry across platform, tenant, and vendor-tenant scopes — replacing today's scattered configuration (platform values in Core's `core_configs`, tenant commerce settings on the tenant row, vendor terms on the `tenant_vendors` pivot) with validated, cached, audited settings storage and per-tenant/actor feature-flag evaluation. Confirmed via code read: `Modules/Settings/` is 100% `nwidart/laravel-modules` scaffold boilerplate — a stub `SettingsController` returning Blade views, empty route files for admin/tenant/vendor, no models, no migrations, no real logic anywhere. This spec is written from `documentation/modules/settings.md` (which already contains a substantial business feature brief) plus the nearest implemented sibling patterns.

## Problem / Current State

The module is scaffolded/missing: `Modules/Settings/App/Http/Controllers/User/SettingsController.php` is the only non-empty file, and it's the default `php artisan module:make-controller` stub (returns `view('settings::index')` etc., no real logic, wrong guard even — it's under `User/` but the only registered route uses `auth:user-api` for a resource that per the business brief should be primarily Admin/Tenant-managed). No models, no migrations, no config registry, no cache/audit integration exist. Without this module, tenant-level operating toggles (`marketplace_enabled`, `guest_checkout_enabled`, tax mode, currency) have no typed home, and there is no feature-flag mechanism anywhere in the codebase.

## Outcome

A typed settings registry (`PlatformSetting`, `TenantSetting`, `FeatureFlag`) with per-key validation, cache-with-invalidation reads, audit-logged writes, and vendor read-only access to their `tenant_vendors` commission/payout terms — built on the same Controller→Service→Repository→Model pattern as every other audited module in this rollout, patterned most closely on `Modules/Core`'s `CoreConfig` key/value/type registry (`specs/022-core-audit`) for the typed-value mechanics and `Modules/Tenant`'s `TenantSetting` entity (already present as a bare table per `specs/027-tenant-audit`'s Key Entities — this spec gives it real behavior) for tenant scoping.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Platform settings CRUD; view/override any tenant's settings; feature-flag rollouts | Global + all tenants |
| Tenant Admin | `tenant-api` | Own tenant settings read/write (whitelisted keys only) | Own tenant |
| Vendor Admin | `vendor-api` | Read own `tenant_vendors` commission/payout terms for the current (dual-scoped, per `specs/030-vendor-audit`) workspace | Own vendor + current tenant, read-only |
| Customer | `user-api` | None directly — storefront reads public config via Core, not this module | N/A |

## User Stories

- As a **Platform Admin**, I want **typed, validated settings with defaults**, so that a mistyped key or invalid value can never reach runtime behavior.
- As a **Tenant Admin**, I want **to toggle `marketplace_enabled` and `guest_checkout_enabled` for my own tenant**, so that I control my store's operating mode.
- As a **Vendor Admin**, I want **to see my commission rate and payout schedule for the current tenant workspace**, so that settlement is predictable.
- As a **maintainer**, I want **every settings write audited with old/new values**, so that configuration drift and unauthorized changes are traceable.

## Functional Requirements

### Platform Settings (Admin-only)

**REQ-032-001**: Platform Admins can read and update platform-wide settings via a typed key registry (`PlatformSetting`), rejecting unknown keys and values that don't match the key's registered type/allowed-values rule.
- Acceptance: `GET /api/admin/v1/settings/platform` returns all platform settings; `PUT` with an unregistered key returns 422; `PUT` with a value of the wrong type for a registered key returns 422.

### Tenant Settings

**REQ-032-002**: Platform Admins can view/override any tenant's settings; Tenant Admins can read/write only their own tenant's whitelisted settings keys.
- Acceptance: `GET|PUT /api/admin/v1/settings/tenants/{id}` works for any tenant as Admin; `GET|PUT /api/tenant/v1/settings` only ever reads/writes the authenticated tenant's own row, resolved from guard context (never the request body), with cross-tenant access via a mismatched ID returning 404.

**REQ-032-003**: A new tenant is seeded with a `TenantSetting` row populated from platform defaults at provisioning time.
- Acceptance: Creating a new `Tenant` (via `Modules/Tenant`) results in a corresponding `TenantSetting` row with platform-default values, with no manual seeding step required.

### Vendor-Tenant Settings (Read-Only for Vendors)

**REQ-032-004**: Vendor Admins can read (never write) their commercial terms for the currently-active, dual-scope-validated tenant workspace (per `specs/030-vendor-audit`'s `ResolveVendorTenantMiddleware`).
- Acceptance: `GET /api/vendor/v1/settings/tenant-context` returns commission/payout data for `(vendor_id = mine, tenant_id = active workspace)`; any other pair, or an unapproved workspace, returns 404 (not the data, not 403).
- **Scope correction (2026-07-30):** `tenant_vendors` carries `commission_percentage`, `status`, `approved_at` and `notes` — there is no `payout_schedule` and no `auto_publish_products` column, contrary to this spec's original text and `documentation/modules/settings.md`. As built, the endpoint returns `commission_percentage` + `status`/`approved_at` from `tenant_vendors`, the vendor's own `vendor_payout_accounts` rows for that workspace (provider, reference, verification) as the payout dimension, and the tenant-level `vendor_product_auto_publish` / `marketplace_mode` / `return_window_days` defaults from `tenant_settings`. `notes` is excluded — it is internal admin commentary, not a term disclosed to the vendor.

### Feature Flags

**REQ-032-005**: A `FeatureFlagService::isEnabled(key, tenantId, actor)` evaluates a boolean flag, checking a tenant-specific override first, falling back to a platform-wide default.
- Acceptance: A flag with a tenant-specific `true` override and a platform-wide `false` default evaluates `true` for that tenant, `false` for every other tenant.

### Caching and Auditing

**REQ-032-006**: Settings reads are served from cache (`settings:{scope}:{tenant_id?}:{key}`), populated from DB on miss; writes synchronously invalidate the relevant cache key(s) before the write's transaction commits its response.
- Acceptance: A setting read immediately after a write reflects the new value (no stale-cache window within the same or a subsequent request).

**REQ-032-007**: Every settings write creates an audit entry (scope, key, old value, new value, actor) via the existing audit-trail mechanism (`created_by`/`updated_by` polymorphic pattern used elsewhere, or `Modules/AuditLog` once implemented — decided in Clarifications given `AuditLog` doesn't exist yet).
- Acceptance: Every successful settings write results in a retrievable audit record; encrypted-value writes redact the value in the audit entry.

### Settings Export / Import (added 2026-07-30)

**REQ-032-009**: Platform Admins can export a tenant's settings as a portable payload and apply that payload — or clone another tenant's settings directly — onto a target tenant, for onboarding.
- Acceptance: `GET /api/admin/v1/settings/tenants/{id}/export` returns `{version, exported_at, source_tenant_id, settings}` containing only registry-registered keys; `POST /api/admin/v1/settings/tenants/{id}/import` accepts either that `settings` block or a `source_tenant_id`, validates every key exactly as a direct `PUT` would (unknown key → 422, bad value → 422), and rejects a payload whose `version` is newer than supported.
- The payload must be re-importable verbatim: an export → import → export cycle produces an identical `settings` block.
- Tenant Admins may export their own settings (`GET /api/tenant/v1/settings/export`) but may **not** import: an import writes keys (`payment_gateway`, `vendor_product_auto_publish`) the `tenant_writable` whitelist forbids them from setting individually, so exposing it there would be a bypass.
- Originally listed under Out of Scope as "listed as a TODO in the source doc, not part of this spec's MVP"; implemented on request after the rest of the module shipped.

### Encryption

**REQ-032-008**: Settings marked `is_encrypted = true` (e.g. payment gateway credentials) are stored encrypted and never returned in plaintext to any non-admin surface.
- Acceptance: An encrypted setting's value is unreadable directly from the database; API responses for non-admin guards never include the plaintext value; Admin responses either omit it or return a masked representation (decided in Clarifications).

## Compliance Gaps

N/A — this is an IMPLEMENT spec (module has no real code today); there is nothing to audit against. The "gap" is the entire feature's absence.

## Success Criteria

- No settings write can persist an unregistered key or a type-mismatched value.
- A tenant admin can toggle `marketplace_enabled`/`guest_checkout_enabled` for their own tenant and see the effect within the same request cycle (cache invalidated synchronously).
- A vendor admin sees only their own commission/payout terms for their currently-active, approved tenant workspace — never another vendor's or another tenant's.
- Every settings write is auditable with old/new values.
- Encrypted settings never appear in plaintext outside the Admin surface.
- New tenants are automatically seeded with default settings at creation time.

## Tenant Isolation Rules

- `TenantSetting` rows are keyed by `tenant_id`, resolved from guard context on the Tenant surface — never the request body.
- Vendor-tenant settings reads reuse `specs/030-vendor-audit`'s dual-scope enforcement (`vendor_id` + approved `tenant_id`) — no new resolution mechanism invented here.
- Cross-tenant settings access (Tenant surface) returns 404, matching the anti-enumeration pattern used throughout this rollout.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| PlatformSetting | Flat key/value/type registry, platform-wide. **New table** created by this module | No |
| TenantSetting | One row per tenant — currency, timezone, tax mode, marketplace toggle, guest checkout, return window. **The table and model ALREADY EXIST** in `Modules/Tenant` (`2026_06_20_010000_create_tenant_settings_table`, `Modules\Tenant\App\Models\TenantSetting`) — entirely unwired before this spec. Settings adds behaviour + audit columns; it does NOT create the table | Yes |
| FeatureFlag | Boolean flag, `tenant_id` nullable (null = platform-wide default) | Optional (nullable) |
| (Read model only) Vendor-Tenant terms | Commission/payout data already living on `tenant_vendors` (`Modules/Vendor`) — Settings reads it, doesn't own the table | Dual (tenant + vendor) |

## Reference Modules

- `Modules/Core`'s `CoreConfig` (`specs/022-core-audit`) — the closest existing pattern for a typed key/value/type registry (`type`, `key`, `value`, `section` fields); `PlatformSetting` should mirror this shape rather than inventing a new one.
- `Modules/Tenant` (`specs/027-tenant-audit`) — `TenantSetting` already exists as a bare entity in Tenant's Key Entities table; this spec is what gives it real Controller/Service/Repository behavior. Tenant provisioning hook for REQ-032-003 should follow Tenant's existing Observer pattern (`TenantObserver`).
- `Modules/Vendor` (`specs/030-vendor-audit`) — the `ResolveVendorTenantMiddleware` this spec's REQ-032-004 directly reuses.
- `Modules/Admin`/`Modules/TenantAdmin` (`specs/025`, `specs/028`) — ACL config (`config/acl.php`, `config/tenant_acl.php`, `config/vendor_acl.php`) shape and the standard Controller→Service→Repository→Model layering to imitate throughout.

## Documentation Sources

- `documentation/modules/settings.md` (primary source — contains a full business feature brief, key entities, workflows, rules, and three explicitly flagged "Open decisions," resolved in Clarifications below)
- `documentation/ecommerce-roadmap.md`
- `documentation/business-rules.md`, `documentation/api-reference.md`
- `.specify/memory/constitution.md`

## Edge Cases

- What happens to `TenantSetting` reads for a tenant provisioned before this module existed (no seeded row)? → REQ-032-003's seeding logic should be paired with a one-time backfill task for existing tenants, tracked in `/speckit.tasks`, not a spec-level requirement change.
- What happens when a vendor's `tenant_vendors` relationship is suspended after having been approved — does REQ-032-004 immediately stop returning data? → Yes, since it reuses `specs/030-vendor-audit`'s middleware, which validates `status=approved` on every request; a suspension takes effect on the very next request.
- Cache invalidation races on multi-instance deploys (flagged in `documentation/modules/settings.md`'s Risks section) → Out of scope for this spec's initial implementation; use Laravel's standard synchronous cache-forget-then-write pattern (no cache tags/versioned keys in v1) per Clarifications' Convention Over Invention answer.

## Assumptions

- REQ-032-007's audit mechanism uses the existing polymorphic `created_by`/`updated_by` pattern already used platform-wide (not a dependency on the not-yet-implemented `Modules/AuditLog`), per Clarifications — Settings should not block on a Tier 9 module that hasn't been speced yet.
- Feature flags are boolean-only in this spec (no percentage rollouts) — the simplest version satisfying the documented MVP user stories, per Clarifications.

## Dependencies

- **Requires**: Tenant (027, audited), Vendor (030, audited — provides the dual-scope middleware), Core (022, audited — provides the `CoreConfig` pattern reference). Currency and Tax (Tier 8, not yet audited) are referenced by `TenantSetting`'s `currency_id`/`tax_mode` fields but this spec only needs their *identifiers* (foreign keys), not their audited-compliant behavior, so it is not blocked on their audits completing first.
- **Enables**: Every future module needing typed configuration or feature-flag gating (Order, Payment, Storefront, etc. in later tiers).

## Out of Scope

- No migration of `Modules/Core`'s existing `core_configs` data into `PlatformSetting` — Core remains the public-read layer for its own existing keys; `PlatformSetting` is a new, separate registry for Settings-owned keys (per Clarifications, Open Decision #1).
- No secrets-manager integration — encryption uses Laravel's built-in `encrypted` cast (per Clarifications, Open Decision #2).
- No percentage-based feature flag rollouts — boolean only in v1 (per Clarifications, Open Decision #3).
- No dependency on `Modules/AuditLog` (not yet implemented) — uses the existing polymorphic audit-column pattern instead.
- ~~No settings export/import for tenant onboarding (listed as a TODO in the source doc, not part of this spec's MVP).~~ — **implemented 2026-07-30 as REQ-032-009**, after the rest of the module shipped.

## Clarifications

### Session 2026-07-07

- Q (Open Decision #1 from `documentation/modules/settings.md`): Should Core's `core_configs` be migrated into `platform_settings`, or should Core remain the public-read layer with Settings as a separate, new typed-write layer? → A: Keep them separate — Core remains the public-read layer for its existing keys (logo, contact info, mobile app config, etc.); `PlatformSetting` is a new registry for settings this module introduces (payment provider registry, global maintenance mode, platform-wide limits). Rationale: migrating `core_configs` is a data-migration project of its own, already-consuming modules would need updating, and it's explicitly flagged as an "Open decision," not a requirement — the minimal, Convention-Over-Invention path is to add the new registry alongside the existing one rather than touch a stable, already-audited (`specs/022-core-audit`) module's data.
- Q (Open Decision #2): Laravel's `encrypted` cast, or a secrets-manager integration, for gateway-credential-style settings? → A: Laravel's built-in `encrypted` Eloquent cast. Rationale: zero new infrastructure dependency, already a standard Laravel primitive, and nothing in `documentation/tech-stack.md` or the constitution calls for a secrets manager — introducing one would be inventing new infrastructure beyond what's needed for the documented MVP scope.
- Q (Open Decision #3): Do feature flags support percentage rollouts in v1, or boolean only? → A: Boolean only. Rationale: the documented MVP user stories (`documentation/modules/settings.md` lines 94-101) only describe on/off toggles; percentage rollouts are unrequested complexity for this spec's scope and can be added later as a additive enhancement without a breaking schema change (a `rollout_percentage` column can be added to `feature_flags` in a future migration without touching `is_enabled`'s existing semantics).

### Session 2026-07-30 — Implementation Corrections

Four of this spec's premises did not survive contact with the codebase. All were resolved in favour of what the code actually contains; no requirement changed in intent.

1. **`tenant_settings` already exists.** `plan.md` said "the table doesn't yet exist in code, so this spec creates it fresh under `Modules/Settings`". It does exist — `Modules/Tenant/Database/migrations/2026_06_20_010000_create_tenant_settings_table.php`, with `Modules\Tenant\App\Models\TenantSetting` and `TenantSettingFilter` alongside it — but nothing references it: no service, repository, controller, route or provisioning. Creating it again would have been a duplicate-table migration collision. **As built:** the model stays owned by `Modules/Tenant`; `Modules/Settings` owns the behaviour (registry, repository, service, controllers) and adds ONE additive migration (`add_audit_columns_to_tenant_settings_table`) for REQ-032-007's actor columns.
2. **The real column names differ from `data-model.md`.** The live table has `allow_guest_checkout` (not `guest_checkout_enabled`), `vendor_marketplace_enabled` + `marketplace_mode` (not `marketplace_enabled`), plus `tax_percentage`, `payment_gateway`, `shipping_origin_country_id`, `shipping_origin_city_id`, `logo`, `favicon`, `low_stock_threshold` and `vendor_product_auto_publish`. **As built:** the registry uses the real column names. `logo`/`favicon` are deliberately unregistered — they are file uploads owned by Tenant's own pipeline, not typed scalar settings.
3. **`tenant_vendors` has no payout schedule.** See the scope correction under REQ-032-004.
4. **`maintenance_mode` is already a Core key.** This spec described `PlatformSetting` as the home for "global maintenance mode", which would have re-created exactly the scattering the module exists to end. **As built:** `PlatformSetting`'s key space is the tenant-provisioning `default_*` defaults (which give REQ-032-003 a real source), the payment-provider registry, and platform limits — with an explicit ownership rule in `config/settings_registry.php` forbidding any key Core already owns.

Two further items were impossible as literally specified:

- **Conditional `encrypted` cast (REQ-032-008 / T029).** Eloquent casts are declared per MODEL, so `$casts` cannot encrypt "only rows where `is_encrypted = true`" — it is all rows or none. **As built:** a `value` accessor/mutator on `PlatformSetting` consults the registry for the row's key. The registry, not the DB column, is the source of truth, which also avoids depending on the attribute-fill order of `is_encrypted` vs `value`. Encrypted values are masked (`********`) on every surface including Admin.
- **`unique(tenant_id, key)` on `feature_flags` (T007).** SQL treats NULLs as distinct in a unique index, so the constraint does not prevent two platform-wide rows for one key. **As built:** the index is kept (it does constrain tenant overrides) and platform-row uniqueness is enforced in `FeatureFlagRepository::upsert()` via `whereNull('tenant_id')` + `firstOrNew`, pinned by a regression test.

## Notes

- All three "Open decisions" explicitly flagged in the source documentation were resolved above using Convention Over Invention and MVP-scope discipline, consistent with how every other spec in this rollout resolves ambiguity. No requirement in this spec depends on an unresolved decision.
- 51 feature tests written AND executed (`php artisan test --testsuite=Settings` — all passing; 34 for REQ-001..008, a further 17 for REQ-032-009). Every other suite was benchmarked before and after the change: Core 13F/9P, Tenant 12F/13P, TenantAdmin 5F/17P, Admin 3F/16P, Auth 8F/22P, User 6F/22P, Area 1F/24P, Pricing 1F/26P, Vendor 29P, VendorAdmin 31P, Notification 48P — identical counts with and without this work, i.e. those failures are pre-existing and unrelated.
- **Bug found by the export/import round-trip test, fixed 2026-07-30:** boolean settings were registered with `in:1,0`, but `SettingType::cast()` emits real JSON booleans, so an exported payload was rejected on import (`false` is not `0`). Boolean rules are now `boolean` (accepting true/false/1/0), and all storage funnels through `SettingType::normalizeForStorage()` — necessary because `(string) false` is the empty string in PHP, which would have read back as `true` on the next cast. This also fixes a latent bug on the plain `PUT` surfaces, which likewise could not accept a JSON `false`.
