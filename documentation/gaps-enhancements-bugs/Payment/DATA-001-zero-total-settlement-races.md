# [DATA] Zero-total settlement races

**Module:** Payment
**Category:** data
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Services/PaymentService.php:391-423`
- `Modules/Payment/Database/migrations/2026_06_20_210200_create_payments_table.php:11-30`

**Related code:**
- `Modules/Payment/tests/Feature/PaymentServiceTest.php:139-155`
- `Modules/Payment/App/Events/PaymentSucceeded.php`

**Related documentation:**
- `documentation/business-rules.md:103-105`

**Related specs:**
- `specs/051-payment/spec.md:181-198`

## Description

Zero-total settlement performs an unlocked `exists()` followed by create/update/event dispatch. The payments schema has no uniqueness constraint for one `system_credit` settlement per order. Two workers can both observe no row and create paid settlements.

## Evidence

The service's idempotency is check-then-act only. The migration indexes `(tenant_id, order_id)` but does not make an order/provider settlement unique. The test calls the method sequentially, not concurrently.

## Expected behavior

Exactly one synthetic capture and one success reconciliation exist per zero-total order under retries and concurrency.

## Actual behavior

Concurrent paths can insert multiple paid rows and dispatch `PaymentSucceeded` repeatedly.

## Why it matters

Duplicate synthetic captures distort reporting and can repeat gift-card, wallet, loyalty, commission, and fulfilment effects.

## Root cause

Application-level existence checking substitutes for a locked/upserted database invariant.

## Reproduction / Failure scenario

1. Two workers call `ensureZeroTotalSettlement()` for one order.
2. Both pass `exists()` before either insert commits.
3. Both insert and schedule success events.

## Suggested direction

Add an enforceable one-settlement-per-order invariant and create it through a locked transaction or atomic upsert; dispatch once after commit.

## Tests required

- Concurrent settlement produces one row and one event.
- Retried checkout/pay calls return the existing settlement.
- Non-zero orders cannot receive system-credit settlement.

## Affected modules

- Order, Wallet, GiftCard, Loyalty, Commission, and Reports.

## Dependencies / Related findings

- `BUG-005-payment-initiation-is-not-idempotent-or-compensated.md`

## Recommendation

Fix before production — this is an exactly-once financial invariant.

## Acceptance criteria

- The database prevents duplicate system-credit settlement for one order.
- Concurrent/retried callers converge on one row and one reconciliation event.

## Resolution (2026-08-14)

`PaymentService::ensureZeroTotalSettlement()` now wraps the check-then-create in `DB::transaction()` and locks the Order row (`lockForUpdate`) before the existence check — a second concurrent caller blocks until the first commits and then observes the already-created settlement. `PaymentSucceeded` continues to dispatch via `DB::afterCommit()`.
