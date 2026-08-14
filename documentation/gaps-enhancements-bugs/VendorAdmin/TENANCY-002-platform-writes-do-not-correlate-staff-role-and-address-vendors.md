# [TENANCY] Platform writes do not correlate staff, role, and address vendors

**Module:** VendorAdmin
**Category:** tenancy
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/VendorAdmin/App/Http/Requests/Admin/VendorAdmin/StoreVendorAdminRequest.php:17-23`
- `Modules/VendorAdmin/App/Http/Requests/Admin/VendorAdmin/UpdateVendorAdminRequest.php:12-20`
- `Modules/VendorAdmin/App/Services/VendorAdminService.php:139-169`

**Related code:**
- `Modules/VendorAdmin/Database/migrations/2026_06_20_040200_create_vendor_admins_table.php:11-25`
- `Modules/VendorAdmin/Database/migrations/2026_06_27_010100_create_vendor_admin_addresses_table.php:12-29`
- `Modules/VendorAdmin/App/Models/VendorAdmin.php:96-106`

**Related documentation:**
- `documentation/modules/vendor-admin.md:333-349`
- `documentation/business-requirements/vendor-admin.md:104-120`

**Related specs:**
- `specs/031-vendor-admin-audit/spec.md`

## Description

Platform Admin staff requests validate vendor and role independently, so a staff row can reference vendor A and vendor B's role. Update also permits changing `vendor_id`; the service loads the old staff model, updates the base row through a separate repository instance, then stamps nested address data with the old model's vendor ID. The database has independent foreign keys but no cross-table ownership constraint.

## Evidence

- Admin store/update use separate `exists:vendors,id` and `exists:vendor_roles,id` rules.
- No validation correlates `vendor_roles.vendor_id` with the submitted staff vendor.
- Update accepts vendor reassignment while retaining or accepting a role.
- Address update uses `$vendorAdmin->vendor_id` from the pre-update model after the repository writes the base record.
- Schema ensures each referenced ID exists, but not that staff, role, and address belong to one vendor.

## Expected behavior

Every committed vendor-admin aggregate has one consistent vendor: its role and personal address belong to the same vendor as the staff account. Reassignment is either prohibited or performed atomically with validated role/address reconciliation.

## Actual behavior

Platform writes and imports can create mismatched ownership; vendor reassignment can leave the address on the prior vendor even when request inputs appear valid.

## Why it matters

A staff member may authenticate under one vendor while inheriting another vendor's role definition, and personal address data can appear under the wrong organization.

## Root cause

Vendor ownership is modeled as independent foreign keys rather than an aggregate invariant enforced by correlated validation and transactional service logic.

## Reproduction / Failure scenario

1. Create role RA for vendor A and staff SB for vendor B.
2. Platform Admin updates SB with `vendor_id = B` and `role_id = RA`; validation passes.
3. SB logs into vendor B but `hasPermission()` evaluates vendor A's role.
4. Alternatively, move an account with an address from A to B; the address update remains stamped A.

## Suggested direction

Use correlated role validation for every Admin write/import. Make vendor ownership immutable where possible; otherwise implement an explicit reassignment transaction that selects a valid destination role and restamps or recreates dependent rows. Add a database-level composite ownership constraint where the schema supports it.

## Tests required

- Admin store/update reject a role owned by a different vendor.
- Reassignment cannot preserve a foreign role.
- Address vendor always equals its owning staff vendor after update/reassignment.
- Import enforces the same aggregate invariant.
- Concurrent reassignment cannot leave a partially moved aggregate.

## Affected modules

- Auth — consumes the mismatched role for authorization.

## Dependencies / Related findings

- [TENANCY-001](TENANCY-001-vendor-portal-import-can-write-another-vendors-staff.md)

## Recommendation

Enforce staff-role-address vendor correlation before allowing further role assignment or vendor reassignment.

## Acceptance criteria

- A vendor admin cannot reference a role or address owned by another vendor.
- Reassignment is atomic and reconciles all dependent ownership.
- Direct, import, and concurrent writes share the same invariant checks.

## Resolution

Admin `Store`/`UpdateVendorAdminRequest` now validate `role_id` with
`Rule::exists('vendor_roles', 'id')->where('vendor_id', $this->input('vendor_id'))`
instead of an independent `exists:vendor_roles,id` check, so a role from a
different vendor is rejected at validation. `VendorAdminService::updateOne()`
now (a) clears `role_id` when `vendor_id` is reassigned without an explicit
new (already-correlated) role, instead of silently preserving a foreign
role, and (b) stamps the nested profile/address rows with the *post-update*
vendor_id (previously read from the stale pre-update model). The importer's
`buildValidationRules()` applies the same `vendor_id`-correlated role
existence rule for both the Platform Admin and vendor-scoped surfaces.
Concurrent-reassignment tests were not added in this pass.

