# [BUG] Concurrent refunds can jointly over-reverse commission

**Module:** Commission
**Category:** bug
**Severity:** critical
**Priority:** P0
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Actions/ReverseCommissionAction.php:87-103`
- `Modules/Commission/App/Actions/ReverseCommissionAction.php:115-128`

**Related code:**
- `Modules/Commission/App/Actions/ReverseCommissionAction.php:134-155`

**Related specs:**
- `specs/057-commission/spec.md:191-192`

## Description

The reversal planner locks the commission and calculates remaining headroom in one transaction, returns the plan, and commits. The adjustment is inserted in a second transaction after the lock has been released.

## Evidence

Two different refunds can both acquire the row lock sequentially before either adjustment exists, calculate the same cap, release the lock, and then each persist a distinct adjustment allowed by the `(refund_id, order_item_id)` unique key.

## Expected behavior

Cap calculation and adjustment insertion occur under one continuous lock so the second refund observes the first committed reversal.

## Actual behavior

Concurrent refunds can jointly create negative adjustments exceeding the original commission amount.

## Why it matters

Over-clawback understates vendor liability, distorts settlements, and creates a financial ledger state that later application logic cannot safely repair.

## Root cause

The atomic financial operation was split into independent planning and writing transactions.

## Reproduction / Failure scenario

1. Start two refunds against one commission with remaining headroom of 10.00.
2. Each plans an 8.00 reversal before either writes.
3. Both unique refund rows insert.
4. The ledger reverses 16.00 against 10.00.

## Suggested direction

Lock, recompute cumulative eligible reversals, cap, insert, and update status inside one transaction. Retain the unique refund key as replay defense, not concurrency serialization.

## Tests required

- A real two-connection concurrency test for different refunds on one commission.
- The second transaction sees the first adjustment and caps at remaining cents.
- Rollback leaves neither adjustment nor status mutation.

## Affected modules

- Refund and SettlementPayout.

## Dependencies / Related findings

- `BUG-003-full-reversals-do-not-mark-commission-reversed.md`
- `BUG-004-manual-adjustments-distort-refund-clawback-caps.md`

## Recommendation

Treat this as a release-blocking financial integrity defect.

## Acceptance criteria

- Reversal planning and persistence share one row-lock transaction.
- Concurrent cumulative reversals never exceed original commission by one cent.
- Replay remains idempotent.

## Review status update

Fixed on 2026-08-14. `ReverseCommissionAction` now locks, rechecks idempotency, recomputes headroom, inserts the reversal adjustment, and updates lifecycle status inside one transaction.
