# [DATA] Tenant settings persist closed sets as database-native enums

**Module:** Tenant
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Tenant/Database/migrations/2026_06_20_010000_create_tenant_settings_table.php:20`
- `Modules/Tenant/Database/migrations/2026_06_20_010000_create_tenant_settings_table.php:28`
- `Modules/Tenant/App/Models/TenantSetting.php:26-57`

**Related code:**
- `Modules/Settings/App/Services/TenantSettingService.php`

**Related documentation:**
- `.specify/memory/constitution.md`
- `documentation/business-rules.md`
- `documentation/modules/tenant.md`

**Related specs:**
- `specs/027-tenant-audit/spec.md` — incorrectly marked migrations compliant

## Description

`tenant_settings.tax_mode` and `marketplace_mode` use database-native string enum columns. Project rules require integer-backed PHP enums stored as `tinyInteger`, starting at value 1. The model currently treats both values as untyped strings.

## Evidence

The creation migration declares `enum('tax_mode', [...])` and `enum('marketplace_mode', [...])`; no later migration converts either column. `TenantSetting::$casts` contains no enum cast for them.

## Expected behavior

Closed sets are represented by project-standard integer-backed enums with the helper set and stored in tiny integer columns. Schema evolution remains additive and portable between supported databases.

## Actual behavior

Allowed values and defaults are embedded in DB-native enum definitions and repeated as raw strings in application behavior.

## Why it matters

Changing an allowed setting requires engine-specific schema alteration, application values have no typed state contract, and SQLite/MySQL behavior can drift. This directly violates a mandatory persistence convention.

## Root cause

The settings migration predates or bypassed the project's standardized enum persistence policy.

## Reproduction / Failure scenario

1. Add a new tax or marketplace mode in application code.
2. Persist it without first altering the database-native enum definition.
3. The database rejects the value or behaves differently by engine, despite application-level acceptance.

## Suggested direction

Introduce integer-backed `TaxMode` and `MarketplaceMode` enums, add a reversible data migration mapping existing strings to non-zero tiny integers, and cast/validate through the enums.

## Tests required

- Migration preserves every existing setting value during forward and rollback paths.
- Every enum value persists and round-trips through model casts.
- Invalid values are rejected consistently by request and database constraints.

## Dependencies / Related findings

None identified.

## Recommendation

Schedule for next release — remediate before adding more modes or relying on cross-engine parity.

## Acceptance criteria

- Both columns are tiny integers with reversible value mapping.
- Both PHP enums implement the standard helper set and start at 1.
- Model casts and request validation use the enum values.
- No DB-native enum remains in `tenant_settings`.
