# [BUG] Refund initiation is not idempotent

**Module:** Refund
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** fixed (2026-08-14)
**Confidence:** high

**Location(s):**
- `Modules/Refund/App/Http/Requests/Tenant/Refund/StoreRefundRequest.php:15-24`
- `Modules/Refund/App/Services/RefundService.php:565-615`

**Related code:**
- `Modules/Refund/App/Services/RefundService.php:275-347`
- `Modules/Refund/App/Services/RefundService.php:685-693`
- `Modules/Refund/Database/migrations/2026_06_20_220000_create_refunds_table.php:11-30`

**Related documentation:**
- `documentation/modules/refund.md:184-203`
- `documentation/business-rules.md:111-119`

**Related specs:**
- `specs/052-refund/spec.md:92-104`
- `specs/052-refund/spec.md:108-133`

## Description

Tenant refund creation has no idempotency key or immutable source-decision identity. Retrying the same approved request creates new Refund rows and new provider calls.

## Evidence

The request accepts only lines, amount, method, and reason. `initiate()` always allocates and creates new rows. The provider idempotency key is `refund-{refund.id}`, so every duplicate local row produces a distinct gateway key. The schema has no request/source uniqueness constraint.

## Expected behavior

One logical approval/request should create one stable set of Refund legs and return that result on replay.

## Actual behavior

A timeout, double click, job retry, or repeated API call consumes additional headroom and can dispatch a second refund while still remaining below the captured total.

## Why it matters

Headroom prevents refunding above the order total, but it does not prevent duplicating a smaller intended refund. Customer money can move twice for one decision.

## Root cause

Idempotency was designed only at the already-created Refund-to-provider boundary, not at the initiating business-command boundary.

## Reproduction / Failure scenario

1. On a `100.00` paid order, submit an approved `20.00` refund.
2. Retry the identical request after losing the response.
3. Both calls pass remaining-headroom checks.
4. Two Refund IDs and two distinct provider keys dispatch `40.00` total.

## Suggested direction

Require a tenant-scoped idempotency/source-decision key, persist it on a parent command or allocation group, and enforce uniqueness. Return the original legs on replay and bind provider keys to that stable command plus leg identity.

## Tests required

- Sequential and concurrent replay of one idempotency key returns the same legs.
- Reusing a key with a different payload is rejected.
- OrderReturn and direct tenant commands supply durable source identities.

## Dependencies / Related findings

- `DATA-001-refunds-do-not-identify-their-source-decision.md`
- `../Payment/BUG-012-paymob-refunds-drop-idempotency.md`

## Recommendation

Add command-level idempotency before exposing automated retries.

## Acceptance criteria

- One business refund decision can create at most one allocation group.
- Provider calls reuse stable keys across retries.
- Duplicate commands never consume additional headroom.

## Resolution (2026-08-14)

Added `refund_commands` table (`tenant_id`, `order_id`,
`idempotency_key` unique per tenant, `source_type`/`source_id`,
`initiated_by`) and `refunds.refund_command_id`. `RefundServiceInterface::initiate()`
accepts an optional `idempotencyKey`; a replay (including a concurrent race
caught via the unique-constraint `QueryException`) returns the original legs
instead of allocating again. `StoreRefundRequest` exposes `idempotency_key`;
`OrderReturn::issueRefund()` always supplies `"return-{$return->id}"`. See
[Modules/Refund/App/Services/RefundService.php](../../../Modules/Refund/App/Services/RefundService.php)
`initiate()`/`findByIdempotencyKey()` and
[RefundAllocationTest::test_idempotency_key_replay_returns_the_same_legs](../../../Modules/Refund/Tests/Feature/RefundAllocationTest.php).
