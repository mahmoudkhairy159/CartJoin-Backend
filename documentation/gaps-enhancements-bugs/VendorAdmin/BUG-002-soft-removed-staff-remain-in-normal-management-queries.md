# [BUG] Soft-removed staff remain in normal management queries

**Module:** VendorAdmin
**Category:** bug
**Severity:** medium
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/VendorAdmin/App/Repositories/VendorAdminRepository.php:30-60`
- `Modules/VendorAdmin/App/Repositories/VendorAdminRepository.php:102-143`
- `Modules/BaseModule/App/Repositories/CustomBaseRepository.php:41-64`

**Related code:**
- `Modules/Auth/App/Services/Vendor/AuthService.php:134-142`
- `Modules/VendorAdmin/App/Services/VendorAdminService.php:188-209`
- `Modules/VendorAdmin/App/Http/Controllers/Vendor/VendorAdminController.php:143-188`

**Related documentation:**
- `documentation/modules/vendor-admin.md:82-88`
- `documentation/modules/vendor-admin.md:346-350`

**Related specs:**
- `specs/031-vendor-admin-audit/spec.md`

## Description

Soft removal sets only `deleted_by_user_at`, but normal list/detail repositories do not exclude that marker. Removed staff therefore remain visible and addressable by ordinary show/update/toggle paths. Toggle can set `is_active = 1` while the deletion marker remains, even though Auth explicitly refuses login for marked accounts.

## Evidence

- `deleteAccount()` updates only the marker.
- Vendor list filters only vendor ID plus optional request filters.
- Generic list/detail queries add no `deleted_by_user_at IS NULL` predicate.
- `toggleIsActive()` finds any row and flips the flag without checking/clearing deletion.
- Auth login independently rejects any row with the marker.

## Expected behavior

Normal management queries exclude removed accounts. Removed records are accessible only through an explicit, permission-gated restore/audit surface, and active/deleted states cannot contradict one another.

## Actual behavior

Deleted staff appear alongside active staff and can be updated or toggled into a misleading active-but-still-deleted state that remains unable to authenticate.

## Why it matters

Operators receive inconsistent status, may believe an account is restored when it is not, and ordinary staff actions continue mutating records intended to be removed.

## Root cause

The custom timestamp pattern lacks the query scope and state-machine rules normally supplied by a complete soft-deletion implementation.

## Reproduction / Failure scenario

1. Delete vendor staff through the portal; the row receives `deleted_by_user_at`.
2. List or show staff; the deleted row is still returned.
3. Call toggle-is-active until `is_active = 1`; the endpoint reports success.
4. Login still fails because Auth sees the deletion marker.

## Suggested direction

Centralize active/removal predicates in repository methods, expose an explicit removed-staff/restore workflow, and make delete/restore/toggle atomic state transitions. Do not clear the marker implicitly through generic update.

## Tests required

- Removed staff are absent from normal list/detail/dropdown/export.
- Ordinary update/toggle/destroy cannot mutate removed records.
- Restore alone clears the marker and establishes the intended active state.
- Vendor and Platform Admin restore visibility/authorization are explicit.

## Affected modules

- Auth — correctly rejects the marker and exposes the zombie-state contradiction.

## Dependencies / Related findings

- None.

## Recommendation

Define one staff lifecycle query/state policy rather than treating the timestamp as passive metadata.

## Acceptance criteria

- Normal queries consistently exclude removed staff.
- No record can be active and removed through public workflows.
- Restore is explicit, authorized, auditable, and fully tested.

## Resolution

Added `Modules/VendorAdmin/App/Scopes/NotRemovedScope.php`, a global Eloquent
scope on `VendorAdmin` that excludes `deleted_by_user_at IS NOT NULL` rows
from every normal query (list/show/update/destroy/toggle, both Admin and
Vendor surfaces), with `scopeWithRemoved()`/`scopeOnlyRemoved()` local-scope
escapes. `VendorAdminRepository::restoreAccount()` now explicitly bypasses
the scope to locate the removed row. Toggle/update/destroy on an already
soft-removed id now surface a 404 instead of silently mutating a removed
record. Vendor-portal restore/removed-listing surfaces were not added in
this pass — only Admin's existing `restoreVendorAdminAccount` endpoint.

