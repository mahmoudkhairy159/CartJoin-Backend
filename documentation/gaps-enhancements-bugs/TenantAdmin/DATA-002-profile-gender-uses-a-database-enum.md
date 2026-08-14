# [DATA] Tenant-admin profile gender uses a database-native enum

**Module:** TenantAdmin
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/TenantAdmin/Database/migrations/2025_11_26_092107_create_tenant_admin_profiles_table.php:14-26`
- `Modules/TenantAdmin/App/Models/TenantAdminProfile.php:20-41`

**Related code:**
- `Modules/TenantAdmin/App/Http/Requests/Tenant/TenantAdmin/StoreTenantAdminProfileRequest.php`
- `Modules/TenantAdmin/App/Http/Requests/Tenant/TenantAdmin/UpdateTenantAdminProfileRequest.php`

**Related documentation:**
- `documentation/ai-context.md`
- `AGENTS.md`

**Related specs:**
- `specs/028-tenant-admin-audit/spec.md` — did not cover the profile closed set

## Description

`tenant_admin_profiles.gender` is declared as a database-native string enum. The project requires closed sets to use integer-backed PHP enums starting at 1 and `tinyInteger` persistence. The model has no enum cast, so domain semantics remain duplicated only in the database and request strings.

## Evidence

- Migration declares `enum('gender', ['male', 'female'])`.
- Profile model mass-assigns `gender` but does not cast it to a PHP enum.
- No TenantAdmin gender enum exists; the only module enum is address type.
- The mandatory migration convention explicitly disallows database-native enums.

## Expected behavior

Gender, if retained as a closed set, is represented by a documented integer-backed PHP enum with the standard helper set and a tiny-integer database column; validation derives allowed values from that enum.

## Actual behavior

The schema owns a string enum and the application treats it as an untyped scalar.

## Why it matters

Schema portability suffers, evolution requires database enum alteration, and validation/model/database definitions can drift.

## Root cause

The profile migration predates or bypassed the repository's standardized closed-set convention.

## Reproduction / Failure scenario

1. Compare the migration with the project's enum/migration rules.
2. Add or rename a gender case in application validation.
3. The model accepts no typed value and the DB remains independently restricted to its original strings.

## Suggested direction

Confirm the product taxonomy, create the standard backed enum, migrate existing strings deterministically to integer values, add the model cast, and derive FormRequest validation from enum values.

## Tests required

- Existing male/female rows migrate without loss.
- Model round-trips every backed case.
- Invalid integer/string values are rejected.
- Migration rollback has a documented safe mapping.

## Dependencies / Related findings

None identified.

## Recommendation

Include in the next schema-hardening migration rather than expanding the database enum.

## Acceptance criteria

- No database-native enum remains on `tenant_admin_profiles.gender`.
- A PHP integer-backed enum starts at 1 and implements required helpers.
- Model and validation use the enum as the single source of truth.
- Existing data is migrated and verified deterministically.

