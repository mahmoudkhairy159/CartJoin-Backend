# [BUG] Deactivate route reactivates inactive admins

**Module:** Admin
**Category:** bug
**Severity:** medium
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Admin/routes/admin-api.php:41-51`
- `Modules/Admin/App/Http/Controllers/AdminController.php:150-170`
- `Modules/Admin/App/Repositories/AdminRepository.php:73-84`

**Related code:**
- `Modules/Admin/App/Repositories/AdminRepository.php:131-134`

**Related documentation:**
- `documentation/modules/admin.md:285-294`

**Related specs:**
- `specs/025-admin-audit/spec.md` — preserved the existing deactivate behavior without testing idempotency

## Description

The route and method are named “deactivate,” but the implementation calls `toggleIsActive()`. An inactive account therefore becomes active when the deactivate command is repeated. A separate repository method already expresses idempotent deactivation but is unused by the endpoint.

## Evidence

- The route is `POST /admins/{id}/deactivate`.
- The controller delegates to `toggleIsActive()`.
- The repository flips `1` to `0` and `0` to `1`.
- `deactivateAdmin()` exists and writes `is_active = 0`, showing the two semantics are distinct.

## Expected behavior

A deactivate command is idempotent: the target is inactive after one or many identical requests. Reactivation is a separately named and authorized transition.

## Actual behavior

Retries, double-clicks, replay, or a second operator call can reactivate the account the endpoint says it deactivates.

## Why it matters

API clients cannot safely retry the command, and an account intentionally suspended for security reasons can be restored accidentally.

## Root cause

Toggle semantics were placed behind an action-style route whose contract specifies a single target state.

## Reproduction / Failure scenario

1. Start with an active administrator.
2. Call the deactivate endpoint; the row becomes inactive.
3. Retry the same request after a client timeout.
4. The row becomes active again.

## Suggested direction

Make deactivation set an explicit state and be idempotent. Add a distinct reactivate action or an explicit status-transition endpoint with its own permission and protected-target policy.

## Tests required

- Repeated deactivate requests always leave the target inactive.
- Deactivate never acts as reactivate.
- Reactivation, if supported, has a distinct route, permission, audit event, and state-transition test.

## Dependencies / Related findings

- [SEC-003](SEC-003-deactivate-endpoint-bypasses-rbac.md)

## Recommendation

Fix before production — security-sensitive state commands must be retry-safe.

## Acceptance criteria

- Deactivate is idempotent and always targets `is_active = 0`.
- Reactivation cannot occur through the deactivate route.
- Responses distinguish unchanged, deactivated, and explicitly reactivated outcomes.
