# Phase 0 Research: Admin Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain (resolved in Clarifications). This document records the pattern research behind each fix.

## Decision: Fix `CheckPermission` middleware to return 403 with matching body

- **Rationale**: `auth:admin-api` already handles the "not authenticated" case (401). `CheckPermission` only runs for an already-authenticated admin who lacks a specific permission — the correct HTTP semantics for that is 403 Forbidden, not 401 Unauthorized. Aligning the thrown response's status code and the JSON `statusCode` field also restores the `{data,success,statusCode,message}` envelope contract everywhere else in the codebase already honors.
- **Alternatives considered**: Keep 401 and fix only the body to say `401` (rejected — 401 is semantically wrong for an authenticated-but-unauthorized request, and every other permission-denied path in sibling modules uses 403).

## Decision: Move `ImportAdminsJob` onto the `imports` named queue

- **Rationale**: `documentation/ai-context.md` documents `imports` as the named queue for CSV/Excel import jobs; this is a one-line `->onQueue('imports')` addition at the dispatch call site in `AdminService::import()`, mechanical and zero-risk.
- **Alternatives considered**: None — this is a direct convention match, not a design decision.

## Decision: Replace hardcoded import fallback password with `Str::password()`

- **Rationale**: Per Clarifications, no existing project precedent generates random passwords elsewhere in `Modules/User`/`Modules/Auth` (confirmed via `grep -rn "Str::password\|Str::random.*password\|generateRandomPassword" Modules/` — no hits). `Str::password()` is Laravel's built-in secure random password generator and is the standard framework primitive for exactly this situation — using it avoids inventing a bespoke generation scheme (Principle III).
- **Alternatives considered**: Reject import rows missing a password outright (rejected — this changes existing import behavior/acceptance criteria beyond what the spec calls for; the spec only requires the *fallback value* to stop being predictable, not a stricter validation rule). Add a forced-password-reset flag (rejected — `Admin` has no such column today; adding one is a schema change explicitly out of scope per the spec).

## Decision: Move super-admin delete-protection from `RoleController` into `RoleService`

- **Rationale**: `RoleService` already overrides `updateOne`/`deleteOne` for other guard logic — this is an established in-module pattern, so relocating the `if ($id == 1)` check there (as a named constant, e.g. `Role::SUPER_ADMIN_ID`) is a mechanical, zero-risk move that also satisfies "business logic lives in Services."
- **Alternatives considered**: Leave the check in the Controller but replace the magic number with a constant (rejected — only partially addresses the gap; the business-logic-in-Controller issue is the more significant part of this finding).

## Decision: `UpdateAdminRequest` — replace `request()->id` with `$this->route('id')`

- **Rationale**: `UpdateRoleRequest` in the same module already uses `$this->route('id')` for the identical uniqueness-exclusion purpose — this is a same-module, already-proven pattern, not an external one.
- **Alternatives considered**: None — direct within-module consistency fix.

## Decision: Add `declare(strict_types=1);` to the 15 identified files; add a baseline Feature test suite

- **Rationale**: Both are direct, low-risk convention-compliance additions with no behavior change (strict_types only affects type coercion strictness for scalar type hints, and none of the 15 files currently rely on loose coercion in a way that changes behavior — confirmed by inspection during the audit). The test suite is additive only.
- **Alternatives considered**: None — these are compliance gap closures, not design decisions.

## Confirmed non-issues (documented so they aren't re-flagged in a future audit)

- **`Requests/{Admin,Role}/` entity-first layout** — accepted as an intentional single-surface exception (Admin only ever serves `admin-api`); not remediated by this plan.
- **`AdminService::import()`'s unused `?int $tenantId` parameter** — accepted, inherited from the shared `BaseServiceInterface` contract used by tenant-aware modules too; always `null` here by design.
- **`documentation/modules/admin.md`'s stale `actingAdminId()` reference** — a documentation correction, tracked as a task but not a code change.
