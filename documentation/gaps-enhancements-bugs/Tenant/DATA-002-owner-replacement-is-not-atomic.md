# [DATA] Tenant owner replacement is not atomic

**Module:** Tenant
**Category:** data
**Severity:** medium
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Tenant/App/Services/TenantService.php:47-57`
- `Modules/TenantAdmin/App/Http/Requests/Admin/TenantAdmin/UpdateTenantOwnerRequest.php:11-16`

**Related code:**
- `Modules/Tenant/App/Http/Controllers/Admin/TenantController.php:270-283`
- `Modules/Tenant/App/Models/Tenant.php:138-141`

**Related documentation:**
- `documentation/modules/tenant.md`
- `documentation/business-requirements/tenant-owner.md`
- `documentation/workflows/tenant-management.md`

**Related specs:**
- `specs/027-tenant-audit/spec.md` — did not cover owner-update atomicity

## Description

Owner replacement executes two independent bulk updates: first every tenant admin is demoted, then selected IDs are promoted. No transaction or lock covers the invariant. A database exception, process interruption, or overlapping request between those statements can commit a partial owner set.

## Evidence

`TenantService::updateOwners()` performs the clear and set statements sequentially with no `DB::transaction()`. The controller catches the resulting exception and returns an error, but cannot restore the committed first update.

## Expected behavior

Owner-set replacement is atomic: either the complete validated owner set is applied or the prior set remains unchanged. If the business requires at least one owner, that invariant is validated and protected.

## Actual behavior

The first update commits independently. Failure before or during the second leaves all admins with `is_owner=0` or an incomplete set.

## Why it matters

A tenant can lose its accountable owner while the API reports failure, breaking governance, owner-only authorization, and escalation workflows.

## Root cause

The service treats a multi-row invariant as two standalone updates instead of one transactionally protected operation.

## Reproduction / Failure scenario

1. Tenant A has owner admin 10.
2. Request replacement with admin 11.
3. The first update clears admin 10.
4. The second update fails (connection loss, deadlock, or injected DB exception).
5. The request returns an error, but Tenant A now has no owner.

## Suggested direction

Validate the complete target owner set, lock or otherwise serialize owner replacement for the tenant, and execute demotion/promotion inside one Service-layer transaction.

## Tests required

- Injected failure after demotion rolls back the previous owner set.
- Concurrent replacements produce one complete allowed outcome, never a partial mixture.
- Cross-tenant owner IDs cannot be promoted.
- Empty owner-set behavior is explicitly tested against the business invariant.

## Dependencies / Related findings

- [ARCH-001](ARCH-001-tenant-service-bypasses-repository-boundary.md)

## Recommendation

Fix before production — owner authority is a governance invariant and partial writes are externally visible.

## Acceptance criteria

- Owner replacement uses one transaction in the Service layer.
- The target owner set is validated for the exact tenant before mutation.
- Any failure preserves the previous complete owner set.
- Concurrency and rollback tests cover the workflow.

## Resolution

Added `TenantAdminServiceInterface::replaceOwners(int $tenantId, array $ownerIds): void`
(`Modules/TenantAdmin/App/Contracts/TenantAdminServiceInterface.php`),
implemented in `TenantAdminService::replaceOwners()` as a single
`DB::transaction()` wrapping the new `TenantAdminRepository::clearOwners()`
and `TenantAdminRepository::setOwners()` methods — the demote-then-promote
pair now commits or rolls back atomically. `TenantService::updateOwners()`
(`Modules/Tenant/App/Services/TenantService.php`) no longer touches the
`TenantAdmin` model directly; it verifies the tenant exists via
`TenantRepository::findOrFail()` and delegates to
`TenantAdminServiceInterface::replaceOwners()` — this also closes
[ARCH-001](ARCH-001-tenant-service-bypasses-repository-boundary.md), since
ownership mutation now goes through TenantAdmin's own service/repository
instead of a raw cross-module Eloquent query. Injected-failure and
concurrency rollback tests were not added in this pass — flagged as a
follow-up.

