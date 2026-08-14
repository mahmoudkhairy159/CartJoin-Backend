# [GAP] Refunds bypass required approval controls

**Module:** Refund
**Category:** gap
**Severity:** high
**Priority:** P1
**Status:** open — deferred to spec-kit pipeline (reviewed 2026-08-14; requires a new approval/maker-checker workflow, not a contained refactor)
**Confidence:** high

**Location(s):**
- `Modules/Refund/routes/tenant-api.php:17-37`
- `Modules/Refund/App/Http/Controllers/Tenant/RefundController.php:99-125`
- `Modules/Refund/config/tenant_acl.php:7-14`

**Related code:**
- `Modules/OrderReturn/routes/tenant-api.php:29-57`
- `Modules/OrderReturn/App/Services/ReturnService.php:521-565`

**Related documentation:**
- `documentation/business-requirements/tenant-admin.md:29-35`
- `documentation/business-requirements/tenant-admin.md:59-65`
- `documentation/business-requirements/finance-admin.md:29-50`
- `documentation/business-requirements/finance-admin.md:105-114`

**Related specs:**
- `specs/052-refund/spec.md:309-316`

## Description

A tenant actor with `refunds.create` can immediately allocate and dispatch money. Refund has no request/approval/rejection, threshold, evidence, escalation, or maker-checker boundary for direct/goodwill refunds.

## Evidence

The tenant store action calls `initiate()` directly. ACL separates create from manual settle but defines no approve/reject/escalate permissions. Current actor requirements require tenant/finance approval or rejection according to thresholds. OrderReturn supplies a return approval lifecycle, but direct Refund creation bypasses it.

## Expected behavior

Policy-sensitive refunds should record request and approval decisions, enforce amount/role thresholds, and separate requester from approver when configured before dispatching value.

## Actual behavior

One authorized creator is also the final executor for online and Wallet-destination refunds.

## Why it matters

High-value goodwill refunds and compromised/erroneous admin actions move money without the governance required for a financial system.

## Root cause

Spec 052 deliberately narrowed the MVP to execution and deferred approval; the broader actor requirements were not converged after implementation.

## Reproduction / Failure scenario

1. Grant a tenant admin `refunds.create` but no finance-approval role.
2. Submit a valid refund against any paid order.
3. Refund allocates and dispatches immediately.
4. No second actor, threshold rule, or approval record is consulted.

## Suggested direction

Introduce a refund request/decision workflow or require an approved Return/finance decision source. Add threshold policy, maker-checker rules, dedicated ACL keys, immutable decision audit, and a controlled system actor path for automation.

## Tests required

- Direct refund above threshold cannot self-approve.
- Approved OrderReturn/finance decisions execute exactly once.
- Rejection/escalation moves no money and releases no unauthorized value.
- Cross-tenant decisions return 404.

## Dependencies / Related findings

- `BUG-004-refund-initiation-is-not-idempotent.md`
- `DATA-001-refunds-do-not-identify-their-source-decision.md`
- `BUG-007-manual-refunds-cannot-be-withdrawn.md`

## Recommendation

Make authorization of the refund decision explicit and separate from monetary execution.

## Acceptance criteria

- Every executed refund references an authorized decision and actor/policy snapshot.
- Threshold and separation-of-duty rules are enforced server-side.
- Direct execution cannot bypass the configured approval workflow.
