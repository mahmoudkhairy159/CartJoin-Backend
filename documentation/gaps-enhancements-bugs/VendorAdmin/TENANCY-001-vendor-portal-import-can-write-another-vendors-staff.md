# [TENANCY] Vendor-portal import can write another vendor's staff

**Module:** VendorAdmin
**Category:** tenancy
**Severity:** critical
**Priority:** P0
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/VendorAdmin/App/Http/Controllers/Vendor/VendorAdminController.php:202-226`
- `Modules/VendorAdmin/App/Services/VendorAdminService.php:267-277`
- `Modules/VendorAdmin/App/Jobs/ImportVendorAdminsJob.php:20-35`
- `Modules/VendorAdmin/App/Imports/Concerns/ProcessesVendorAdminImportRows.php:93-103`

**Related code:**
- `Modules/VendorAdmin/App/Imports/Concerns/ProcessesVendorAdminImportRows.php:160-188`
- `Modules/VendorAdmin/App/Imports/Concerns/ProcessesVendorAdminImportRows.php:190-236`
- `Modules/VendorAdmin/App/Providers/RouteServiceProvider.php:92-96`

**Related documentation:**
- `documentation/business-requirements/vendor-admin.md:46-53`
- `documentation/business-requirements/vendor-admin.md:104-120`

**Related specs:**
- `specs/031-vendor-admin-audit/spec.md`
- `specs/077-stancl-tenancy-adoption/spec.md`

## Description

Although the HTTP route validates an approved vendor/tenant workspace, the import API passes neither authenticated vendor ID nor resolved tenant ID into the service/job. Spreadsheet rows supply `vendor_id` and `role_id`; the importer performs only global existence checks, finds existing staff globally by email, and directly creates or updates models. The job explicitly runs without tenancy.

## Evidence

- Vendor controller passes `null` as the import scope and the service ignores its tenant parameter.
- Job payload contains only file path, chunk size, job ID, and override flag.
- Row normalization trusts spreadsheet `vendor_id` and `role_id`.
- Validation accepts any existing vendor and any existing role independently.
- Update overwrites an existing account's `vendor_id`; create persists the spreadsheet vendor directly.
- No authenticated actor/vendor/workspace context survives dispatch.

## Expected behavior

Vendor-portal imports force every row to the authenticated vendor and validated tenant workspace, correlate roles to that vendor, and never use spreadsheet ownership identifiers. Cross-vendor rows are rejected without revealing existence.

## Actual behavior

A vendor admin with `vendor-staff.import` can create staff for another vendor or move an existing email into another vendor, including assigning an unrelated role.

## Why it matters

This is a direct cross-vendor write primitive that bypasses the module's controller ownership checks and can corrupt or take over staff identities in unrelated organizations.

## Root cause

Route-level workspace validation was not propagated into asynchronous import ownership; the same central importer is exposed to both Platform Admin and Vendor Admin surfaces.

## Reproduction / Failure scenario

1. Authenticate as vendor A with an approved tenant workspace and import permission.
2. Upload a row containing vendor B's ID, a chosen vendor-role ID, a new email, and password.
3. The API dispatches a central job without vendor A's identity.
4. The importer validates global IDs and creates the account for vendor B.

## Suggested direction

Split platform and vendor import commands or require an immutable scope DTO. Vendor imports must stamp vendor ID from the authenticated actor, carry the validated tenant/workspace for audit, enforce vendor-owned roles, and reject/mask any ownership columns in the file. Use tenant-aware job middleware where workspace-scoped behavior requires it.

## Tests required

- Vendor imports cannot create, update, move, or infer staff outside the acting vendor.
- Spreadsheet vendor IDs are rejected or ignored and never control persistence.
- Role IDs must belong to the forced vendor.
- Job serialization preserves immutable actor/vendor/workspace audit scope.
- Platform Admin import retains explicitly authorized cross-vendor behavior through a separate path.

## Affected modules

- Auth — authenticates accounts created or moved by this importer.
- Vendor — owns the approved workspace relationship used at the HTTP boundary.

## Dependencies / Related findings

- [TENANCY-002](TENANCY-002-platform-writes-do-not-correlate-staff-role-and-address-vendors.md)
- [BUG-001](BUG-001-import-job-completes-before-queued-chunks.md)

## Recommendation

Disable vendor-portal staff import until ownership is immutable across the entire queued path.

## Acceptance criteria

- Vendor import jobs carry and enforce the authenticated vendor/workspace scope.
- No spreadsheet field can change ownership.
- Cross-vendor role/account writes return a non-enumerating failure.
- End-to-end queued tests prove isolation after request context is gone.

## Resolution

`VendorAdminController::importVendorAdmins()`/`validateImportVendorAdmins()`
(Vendor surface) now pass the authenticated `$this->vendorID` through to
`VendorAdminService::import()`/`validateImport()`, which dispatch the new
`Modules/VendorAdmin/App/Jobs/ImportVendorScopedAdminsJob.php` instead of the
platform-wide job. `ProcessesVendorAdminImportRows` was rewritten so every
row's `vendor_id` is forced to `vendorId()` when non-null (never read from
the spreadsheet), `findExistingVendorAdmin()` scopes its email lookup to
that vendor (a same-email row in another vendor is never treated as
"existing"), and role_id must belong to the acting vendor. The Platform
Admin surface still dispatches `ImportVendorAdminsJob` with vendor scope
`null`, preserving its explicitly authorized cross-vendor behavior. Explicit
end-to-end queued isolation tests were not added in this pass.

