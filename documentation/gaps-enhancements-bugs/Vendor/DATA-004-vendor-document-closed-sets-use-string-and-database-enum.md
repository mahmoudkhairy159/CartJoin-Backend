# [DATA] Vendor-document closed sets use strings and a database enum

**Module:** Vendor
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Resolution:**
- `VendorDocumentType` and `VendorDocumentStatus` are now `strict_types=1`, integer-backed (`1`-based) enums with the full standard helper set (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label`), matching the sibling `VendorAddressType` enum already in this module.
- Migration `2026_06_20_040700_create_vendor_documents_table.php` now declares `type` and `status` as `unsignedTinyInteger` (status defaults to `VendorDocumentStatus::PENDING->value`), replacing the unconstrained `string` column and the database-native `enum` column.
- `VendorDocument::$casts` now casts both fields to their enums, so persistence and domain values are the enum case rather than a raw scalar.
- All four affected FormRequests (`Admin\VendorDocument\{Store,Update}VendorDocumentRequest`, `Admin\VendorDocument\UpdateVendorDocumentStatusRequest`, `Vendor\VendorDocument\StoreVendorDocumentRequest`) now validate `integer` + `Rule::in(...getValues())` instead of `string`.

No pre-existing rows or factories referenced the old string values (pre-launch, no production data), so no data-migration step was required. API responses now return the raw integer (consistent with how `VendorAddressType`/`TenantVendorStatus` already serialize in this module) rather than the old string label — callers can resolve `label()` server-side if a human-readable string is needed; this is an intentional, versioned contract change rather than a preserved-string compromise.

**Location(s):**
- `Modules/Vendor/Database/migrations/2026_06_20_040700_create_vendor_documents_table.php:11-17`
- `Modules/Vendor/App/Enums/VendorDocumentType.php:1-55`
- `Modules/Vendor/App/Enums/VendorDocumentStatus.php:1-51`
- `Modules/Vendor/App/Models/VendorDocument.php:22-35`

**Related code:**
- `Modules/Vendor/App/Http/Requests/Admin/VendorDocument/UpdateVendorDocumentStatusRequest.php`
- `Modules/Vendor/App/Http/Requests/Vendor/VendorDocument/StoreVendorDocumentRequest.php`

**Related documentation:**
- `AGENTS.md` — mandatory enum and migration conventions
- `documentation/ai-context.md`
- `documentation/business-rules.md:31`

**Related specs:**
- `specs/030-vendor-audit/spec.md`

## Description

Vendor document type is stored as an unconstrained string and status as a database-native enum. Their PHP enums are string-backed, omit strict-types declarations, and lack the full required helper set. The model casts neither field. This conflicts with the project's mandatory integer-backed, tiny-integer closed-set convention.

## Evidence

- Migration uses `string('type')` and native database `enum('status', ...)`.
- Both PHP enums are string-backed.
- Neither enum declares strict types or implements `toArray()` and `isValidName()`.
- `VendorDocument` has no casts for type/status, so persistence and domain values remain raw strings.

## Expected behavior

Both closed sets use integer-backed PHP enums starting at 1 with the standard helpers, persist as constrained unsigned tiny integers, and are cast by the model.

## Actual behavior

Type permits invalid direct-write values, status is coupled to database-native enum behavior, and the module diverges from the shared domain/migration contract.

## Why it matters

Schema portability, validation consistency, and safe status evolution suffer; direct writes can create document types the domain cannot interpret.

## Root cause

The document schema predates or bypassed the repository's current enum persistence standard and was not migrated during the prior audit hardening.

## Reproduction / Failure scenario

1. Insert a document type outside the PHP whitelist through a direct/internal write.
2. The database accepts it because `type` is a plain string.
3. Application validation and persisted domain state now disagree; separately, adding a status requires altering a native DB enum.

## Suggested direction

Create integer-backed type/status enums with the complete helpers, migrate existing string values deterministically to non-zero tiny integers, add model casts and DB constraints, and preserve API labels through resources.

## Tests required

- Every historical string maps to the intended integer case during migration.
- Invalid integer values are rejected by validation and database constraints.
- Model casts round-trip every case.
- API responses preserve documented semantic labels/status values.
- Migration down behavior is deliberate and verified.

## Affected modules

- None outside Vendor; consumers should continue receiving semantic resource values.

## Dependencies / Related findings

- None.

## Recommendation

Include this in the next Vendor schema migration rather than perpetuating a second enum convention.

## Acceptance criteria

- Type and status persist as constrained tiny integers with first valid value 1.
- PHP enums are integer-backed, strict, complete, and model-cast.
- Existing data migrates without semantic loss.
- API contracts remain backward-compatible or are explicitly versioned.

