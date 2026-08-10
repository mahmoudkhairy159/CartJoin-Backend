# [BUG] Concurrent capture violates the idempotent return contract

**Module:** Commission
**Category:** bug
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Actions/CreateOrderItemCommissionAction.php:75-95`
- `Modules/Commission/App/Actions/CreateOrderItemCommissionAction.php:106-136`

**Related code:**
- `Modules/Commission/Database/migrations/2026_08_05_260100_extend_order_item_commissions_table.php:36-51`

**Related specs:**
- `specs/057-commission/spec.md:171-174`

## Description

The pre-insert `lockForUpdate()` finds no row during concurrent first capture, so both transactions attempt insertion. The unique key preserves one row, but the loser receives an uncaught database exception instead of the existing record.

## Evidence

The action has no unique-violation recovery or `DuplicateCommissionException` handling around `save()`.

## Expected behavior

All replays and insert races resolve to the one existing commission row without failing the caller.

## Actual behavior

One concurrent caller fails; through the queued listener that exception is swallowed and only logged.

## Why it matters

Idempotency protects stored value but not the API/job contract, creating noisy failures and incomplete batch accounting.

## Root cause

Absent-row locking was mistaken for insert serialization and database uniqueness was not translated into domain idempotency.

## Suggested direction

Catch the exact unique constraint, reload the tenant/order-item row, and return it; rethrow unrelated integrity failures.

## Tests required

- Two-connection first-capture race returns the same row to both callers.
- Only one created event is emitted.
- Unrelated database errors still fail.

## Affected modules

- Order and Payment.

## Dependencies / Related findings

- `BUG-005-capture-failures-are-logged-and-permanently-acknowledged.md`

## Recommendation

Complete the documented idempotency behavior, not only its schema constraint.

## Acceptance criteria

- Duplicate insert races return the committed existing row.
- Callers do not receive a raw constraint exception.
