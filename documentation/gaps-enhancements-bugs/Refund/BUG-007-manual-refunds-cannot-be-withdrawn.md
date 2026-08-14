# [BUG] Manual refunds cannot be withdrawn

**Module:** Refund
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** fixed (2026-08-14)
**Confidence:** high

**Location(s):**
- `Modules/Refund/App/Contracts/RefundServiceInterface.php:41-62`
- `Modules/Refund/App/Services/RefundService.php:728-763`
- `Modules/Refund/App/Services/RefundService.php:847-873`

**Related code:**
- `Modules/Refund/routes/tenant-api.php:20-37`
- `Modules/Refund/App/Models/Refund.php:30-46`

**Related documentation:**
- `documentation/modules/refund.md:107-123`
- `documentation/modules/refund.md:220-222`

**Related specs:**
- `specs/052-refund/data-model.md:84-99`

## Description

MANUAL_PENDING refunds can only be settled to SUCCEEDED. There is no authenticated withdrawal/failure transition even though the schema and documented state machine include it.

## Evidence

The service contract exposes `settle()`, while `markFailed()` accepts only PENDING. Tenant routes expose settle only. `failure_reason` exists, and the spec data model explicitly defines `manual_pending → failed` through admin withdrawal.

## Expected behavior

An authorized finance actor should be able to withdraw an erroneous or no-longer-payable manual refund with actor, reason, timestamp/history, and audit controls.

## Actual behavior

A mistaken manual refund reserves headroom forever unless it is falsely marked paid or edited directly in the database.

## Why it matters

Duplicate, fraudulent, cancelled, or clerically incorrect COD/bank-transfer refunds cannot be corrected safely. Customers may be denied later valid refunds because headroom stays reserved.

## Root cause

Manual settlement was implemented, but the complementary documented terminal failure transition was omitted from contract, service, ACL, route, and tests.

## Reproduction / Failure scenario

1. Create a COD refund, producing MANUAL_PENDING.
2. Discover it was duplicated or payment should not be sent.
3. Attempt to fail/withdraw it through the API.
4. No action exists; the row continues reserving headroom.

## Suggested direction

Add a distinct permissioned withdrawal command with mandatory reason, row lock, actor attribution, history/event entry, cache recomputation, and optional maker-checker thresholds.

## Tests required

- Authorized withdrawal moves MANUAL_PENDING to FAILED exactly once.
- Unauthorized/cross-tenant withdrawal returns 404/403 according to guard rules.
- Withdrawal releases headroom and cannot race successfully with settle.

## Dependencies / Related findings

- `GAP-001-refunds-bypass-required-approval-controls.md`
- `GAP-002-finance-operations-and-reconciliation-are-missing.md`

## Recommendation

Implement the missing lifecycle edge before manual refunds are operated at scale.

## Acceptance criteria

- MANUAL_PENDING has safe, attributable success and withdrawal terminal paths.
- Settle-vs-withdraw races have one winner under a row lock.
- Failed manual rows stop reserving headroom.

## Resolution (2026-08-14)

Added `RefundServiceInterface::withdraw()` (manual_pending → failed, row
locked, actor/reason recorded via new `withdrawn_at`/`withdrawn_by`
columns), the `refunds.withdraw` tenant ACL key, `POST
/api/tenant/v1/refunds/{refund}/withdraw`, `WithdrawRefundRequest`, and
translations. `FAILED` is not in `RefundStatus::headroomReservingValues()`,
so `syncCaches()` after the transition releases the reserved headroom. See
[Modules/Refund/App/Services/RefundService.php](../../../Modules/Refund/App/Services/RefundService.php)
`withdraw()` and
[ManualSettlementTest](../../../Modules/Refund/Tests/Feature/ManualSettlementTest.php)
(`test_manual_pending_refund_can_be_withdrawn`,
`test_withdraw_releases_headroom_for_a_new_refund`,
`test_withdraw_rejects_non_manual_pending_refunds`).
