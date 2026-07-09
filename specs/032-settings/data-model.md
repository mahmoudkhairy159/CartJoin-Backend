# Phase 1 Data Model: Settings Module — Implementation Spec

## New Entities

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| PlatformSetting | `platform_settings` | `key` (unique), `type` (string/boolean/number/file — mirroring `CoreConfig`'s type constants), `value`, `is_encrypted` (bool), `section`, `created_by`/`updated_by` (polymorphic) | No |
| TenantSetting | `tenant_settings` | `tenant_id` (unique, FK cascade), `currency_id` (FK, nullable), `timezone`, `tax_mode`, `marketplace_enabled` (bool), `guest_checkout_enabled` (bool), `return_window_days` (int), `created_by`/`updated_by` (polymorphic) | Yes |
| FeatureFlag | `feature_flags` | `tenant_id` (nullable FK, null = platform-wide), `key`, `is_enabled` (bool), unique `(tenant_id, key)`, `created_by`/`updated_by` (polymorphic) | Optional (nullable) |

## Relationships

- `TenantSetting belongsTo Tenant` (1:1, `tenant_id` unique).
- `FeatureFlag belongsTo Tenant` (nullable — null represents the platform-wide default row for a given `key`).
- Vendor-tenant commission/payout data is **not** a new entity — it's read from the existing `tenant_vendors` table (`Modules/Vendor`), via a Repository call, not duplicated into Settings.

## Validation Rules (typed registry)

- `PlatformSetting`/`TenantSetting` writes validate against a per-key rule (type + allowed values) defined in a registry array within the module (mirroring `CoreConfig`'s type-constant approach) — unknown keys rejected 422, wrong-typed values rejected 422.
- `is_encrypted = true` settings use Laravel's `encrypted` Eloquent cast on the `value` attribute.

## State Transitions

None — settings are simple typed key/value records with no lifecycle beyond create/read/update; `FeatureFlag.is_enabled` is a boolean toggle, not a state machine.
