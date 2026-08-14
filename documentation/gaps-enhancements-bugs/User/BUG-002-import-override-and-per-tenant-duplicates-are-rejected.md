# [BUG] Import override and per-tenant duplicates are rejected

**Module:** User
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/User/App/Imports/Concerns/ProcessesUserImportRows.php:68-103`
- `Modules/User/App/Imports/Concerns/ProcessesUserImportRows.php:280-327`
- `Modules/User/App/Imports/Concerns/ProcessesUserImportRows.php:407-452`
- `Modules/User/Database/migrations/2026_08_10_000400_scope_user_identity_uniques_to_tenant.php:11-23`

**Related code:**
- `Modules/User/App/Http/Requests/Admin/User/ImportUsersRequest.php:31-59`
- `Modules/User/App/Http/Requests/Tenant/User/ImportUsersRequest.php:31-59`

**Related documentation:**
- `documentation/workflows/user-management.md:45-60`
- `documentation/workflows/customer-management.md:9-17`

**Related specs:**
- `specs/029-user-audit/spec.md` — predates the composite identity migration

## Description

The documented `override` option cannot update an existing user because row validation applies unconditional global unique rules before `findExistingUser()` and the override branch run. Those same global rules also reject an identity that exists only in another tenant, despite the live database allowing tenant-local duplicates.

## Evidence

- `processRow()` calls `validateRow()` before it checks `$this->override` or calls the upsert.
- Validation applies global `Rule::unique('users', ...)` rules for username, email, and phone with no tenant predicate and no ignored existing row.
- The later code contains update/skip branches, but a matching existing record cannot pass the earlier uniqueness checks.
- The database now enforces all four identity uniques as composites with `tenant_id`.

## Expected behavior

Within trusted tenant scope, `override=true` validates an existing row while ignoring that exact record and updates it; `override=false` skips it. An identity belonging only to another tenant does not block the import.

## Actual behavior

Both override modes report existing rows as validation failures, while valid cross-tenant duplicate identities are rejected before tenant-scoped upsert logic can run.

## Why it matters

The bulk-update contract is unusable and tenant onboarding cannot import identities that the schema and customer workflow explicitly allow. Operators receive misleading validation errors instead of update/skip statistics.

## Root cause

Uniqueness validation still implements the old global-identity model and is ordered before existing-row resolution.

## Reproduction / Failure scenario

1. Create user A in tenant A.
2. Import a changed row for A with `override=true`; global unique validation fails before `updateUser()`.
3. Import the same identity into tenant B; the global rule fails even though `(tenant B, identity)` is unused.
4. Observe that neither the documented override nor composite-unique behavior is honored.

## Suggested direction

Resolve the candidate existing row inside the trusted tenant first, build tenant-aware unique rules that ignore only that row, and make the override decision explicit. Align preview, admin fan-out, username generation, phone normalization, and upsert lookup with the same scoped identity contract.

## Tests required

- `override=true` updates an existing same-tenant row.
- `override=false` skips and counts that row without validation failure.
- An identity used only by another tenant imports successfully.
- A true same-tenant collision is rejected with stable row diagnostics.
- Preview and execution produce equivalent create/update/skip decisions.

## Affected modules

- TenantAdmin and Auth.

## Dependencies / Related findings

- [TENANCY-001](TENANCY-001-tenant-scoped-identities-use-tenant-agnostic-login.md)
- [SEC-001](SEC-001-imports-create-verified-accounts-with-a-universal-password.md)

## Recommendation

Fix before production — the advertised bulk update and tenant-local identity model currently contradict each other.

## Acceptance criteria

- Override behavior is reachable and matches its documented meaning.
- Every uniqueness check uses the same trusted tenant and normalized identity as persistence.
- Cross-tenant duplicates allowed by the schema are accepted.
- Preview and queued import outcomes are consistent and tested.

## Review status update

Fixed on 2026-08-14. `ProcessesUserImportRows::processRow()` now resolves the candidate existing row (`findExistingUser()`, itself scoped to `data['tenant_id']`) *before* validation and passes it into `validateRow()`, which builds tenant-scoped `Rule::unique(...)->where('tenant_id', $tenantId)->ignore($existingUser?->id)` rules for username/email/phone instead of the old unconditional global-unique rules. The override decision (`$existingUser && ! $this->override` → skip) now runs after a validation pass that no longer spuriously fails on the row's own existing values, and same-tenant in-file duplicate checks are skipped for a resolved existing row (a legitimate update target, not a collision). `upsertUser()` reuses the already-resolved `$existingUser` instead of re-querying. Cross-tenant duplicates (an identity used only in another tenant) no longer block import, since both the existing-row lookup and the uniqueness rules are tenant-scoped.
