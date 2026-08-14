# [DATA] Vendor-admin profile gender uses a database-native enum

**Module:** VendorAdmin
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/VendorAdmin/Database/migrations/2026_06_27_010000_create_vendor_admin_profiles_table.php:14-27`
- `Modules/VendorAdmin/App/Models/VendorAdminProfile.php:20-41`
- `Modules/VendorAdmin/App/Http/Requests/Vendor/VendorAdmin/StoreVendorAdminRequest.php:40-48`

**Related code:**
- `Modules/VendorAdmin/App/Http/Requests/Admin/VendorAdmin/StoreVendorAdminRequest.php:33-41`
- `Modules/VendorAdmin/App/Services/VendorAdminService.php:61-64`

**Related documentation:**
- `AGENTS.md` — mandatory enum and migration conventions
- `documentation/ai-context.md`
- `documentation/modules/vendor-admin.md:155-171`

**Related specs:**
- `specs/031-vendor-admin-audit/spec.md`

## Description

Profile gender is persisted as a database-native `enum('male', 'female')`, validated as raw strings, and returned by a model with no backed-enum cast. This violates the mandatory integer-backed PHP enum plus tiny-integer persistence convention.

## Evidence

- Migration declares a database-native enum.
- No VendorAdmin gender enum exists.
- Model casts JSON and date fields only.
- Store/update requests duplicate the string whitelist.

## Expected behavior

The closed set uses a strict integer-backed PHP enum starting at 1 with the standard helpers, persists as a constrained tiny integer, and is model-cast.

## Actual behavior

Domain meaning is duplicated across schema and requests as strings and tied to database-specific enum behavior.

## Why it matters

Schema portability and safe value evolution suffer, and different write paths can drift from a single domain definition.

## Root cause

The profile migration predates or bypassed the current project-wide enum standard.

## Reproduction / Failure scenario

1. Add or rename a gender value in application validation.
2. The database enum rejects it until a vendor-specific schema alteration is deployed.
3. Any importer/direct writer must separately reproduce the same string whitelist.

## Suggested direction

Introduce the required integer-backed enum and helpers, migrate existing strings to non-zero tiny-integer values, add model casting, and use enum-derived validation.

## Tests required

- Existing male/female rows migrate deterministically.
- Every enum case round-trips through the model.
- Invalid integers are rejected by validation/database constraint.
- API semantic output remains compatible or is explicitly versioned.

## Affected modules

- None outside VendorAdmin.

## Dependencies / Related findings

- None.

## Recommendation

Include the conversion in the next VendorAdmin schema hardening migration.

## Acceptance criteria

- Gender persists as a constrained tiny integer with first valid value 1.
- One strict integer-backed enum owns validation, casting, helpers, and labels.
- Existing data migrates without semantic loss.

## Resolution

Added `Modules/VendorAdmin/App/Enums/Gender.php` (`MALE = 1`, `FEMALE = 2`,
standard helper set, `toLegacy()`/`fromLegacy()` for the old string values —
mirrors `Modules\TenantAdmin\App\Enums\Gender`). The `vendor_admin_profiles`
migration now declares `tinyInteger('gender')` instead of a database-native
enum; `VendorAdminProfile` casts it to the enum; all four Store/Update
VendorAdmin FormRequests (Admin + Vendor) validate `profile.gender` via
`Rule::enum(Gender::class)` instead of `in:male,female`. Since this project
edits migrations in place and drops/recreates the database rather than
stacking migrations, no separate data-backfill migration was added.

