# Quickstart: Verifying the Settings Module Implementation

## Scenario 1: Typed platform settings

1. As Platform Admin, `PUT /settings/platform` with an unregistered key — expect 422.
2. `PUT` a registered key with a wrong-typed value (e.g. string for a boolean key) — expect 422.
3. `PUT` a valid key/value — expect success; `GET` immediately after reflects the new value (cache invalidated).

## Scenario 2: Tenant settings scoping

1. As Tenant A admin, `GET /settings` — expect only Tenant A's settings.
2. Toggle `marketplace_enabled` — expect the change to take effect on the very next `GET`.
3. As Platform Admin, `GET /settings/tenants/{tenant-B-id}` — expect Tenant B's settings, confirming cross-tenant admin visibility works as designed.

## Scenario 3: Vendor-tenant read-only settings

1. As a Vendor Admin approved for Tenant A, with `X-Tenant-ID` = Tenant A, `GET /settings/tenant-context` — expect commission/payout data for that pair.
2. Same vendor, `X-Tenant-ID` = a non-approved tenant — expect 404 (dual-scope middleware, reused from `specs/030-vendor-audit`).

## Scenario 4: Feature flags

1. Set a platform-wide flag to `false`, set a tenant-specific override to `true` for Tenant A — confirm `FeatureFlagService::isEnabled(key, tenantA, actor)` returns `true`, and returns `false` for any other tenant.

## Scenario 5: New tenant provisioning

1. Create a new `Tenant` via `Modules/Tenant` — confirm a `TenantSetting` row is automatically created with platform-default values, no manual step required.

## Scenario 6: Encryption and audit

1. Create a `PlatformSetting` with `is_encrypted=true` — confirm the raw DB value is not plaintext, and no non-admin API response includes the plaintext value.
2. Update any setting — confirm an audit trail (via `created_by`/`updated_by`) records the acting admin/tenant-admin.
