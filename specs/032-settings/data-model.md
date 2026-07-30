# Phase 1 Data Model: Settings Module — Implementation Spec

> **Revised 2026-07-30 to match the codebase.** `tenant_settings` was NOT a new table — it already existed (unused) in `Modules/Tenant`, with different column names from those originally listed here. See spec.md "Implementation Corrections".

## Entities

| Entity | Table | Key Fields | New? | Tenant-Scoped? |
|--------|-------|-----------|------|----------------|
| PlatformSetting | `platform_settings` | `key` (unique), `type` (string/boolean/number — mirroring `CoreConfig`'s type constants, minus `file`: Settings stores typed scalars only), `value`, `is_encrypted` (bool), `section`, `display_name`, `created_by`/`updated_by` (polymorphic) | **New table** | No |
| TenantSetting | `tenant_settings` | `tenant_id` (unique, FK cascade), `currency_id` (FK, nullable), `timezone`, `tax_mode`, `tax_percentage`, `payment_gateway`, `shipping_origin_country_id`, `shipping_origin_city_id`, `logo`, `favicon`, `allow_guest_checkout`, `marketplace_mode`, `vendor_marketplace_enabled`, `low_stock_threshold`, `return_window_days`, `vendor_product_auto_publish` — **all pre-existing**; Settings adds only `created_by`/`updated_by` (polymorphic) | **Pre-existing**, owned by `Modules/Tenant` | Yes |
| FeatureFlag | `feature_flags` | `tenant_id` (nullable FK, null = platform-wide), `key`, `is_enabled` (bool), unique `(tenant_id, key)`, `created_by`/`updated_by` (polymorphic) | **New table** | Optional (nullable) |

`logo` and `favicon` exist on the table but are NOT in the typed registry — they are file uploads owned by Tenant's own upload pipeline, so they never appear on a Settings API surface.

Uniqueness caveat on `feature_flags`: the unique index constrains tenant-override rows only; SQL treats NULLs as distinct, so platform-wide uniqueness per key is enforced in `FeatureFlagRepository::upsert()`.

## Relationships

- `TenantSetting belongsTo Tenant` (1:1, `tenant_id` unique).
- `FeatureFlag belongsTo Tenant` (nullable — null represents the platform-wide default row for a given `key`).
- Vendor-tenant commission/payout data is **not** a new entity — it's read from the existing `tenant_vendors` table (`Modules/Vendor`), via a Repository call, not duplicated into Settings.

## Validation Rules (typed registry)

- `PlatformSetting`/`TenantSetting` writes validate against a per-key rule (type + allowed values) defined in `Modules/Settings/config/settings_registry.php` (mirroring `CoreConfig`'s shape) — unknown keys rejected 422, wrong-typed values rejected 422.
- Tenant keys additionally carry `tenant_writable`; a registered but admin-only key (`payment_gateway`, `vendor_product_auto_publish`) is rejected 422 on the tenant surface rather than silently dropped.
- `is_encrypted = true` settings are encrypted through a `value` accessor/mutator on `PlatformSetting` that consults the registry, **not** a `$casts` entry — Eloquent casts are per-model and cannot be applied to a subset of rows. Encrypted values are masked (`********`) on every API surface, Admin included.

## State Transitions

None — settings are simple typed key/value records with no lifecycle beyond create/read/update; `FeatureFlag.is_enabled` is a boolean toggle, not a state machine.
