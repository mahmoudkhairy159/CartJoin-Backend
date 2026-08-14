# [BUG] Wallet capture failure leaves paid orders pending

**Module:** Wallet
**Category:** bug
**Severity:** critical
**Priority:** P0
**Status:** partially mitigated (2026-08-14)
**Confidence:** high

**Resolution:** `WalletCheckoutService::capture()` now opens a durable,
deduplicated Wallet recovery case for every capture-time conflict —
`WalletStateConflictException` (any error code, not only the three
previously selected) and `WalletIdempotencyConflictException` — before
rethrowing. This closes the "excluding several possible failures" gap and
means a capture failure that reaches the Payment listener always leaves
durable evidence, not just a log line. Full resolution is still open: the
release-blocking defect is that `PaymentSucceeded`'s listener
(`Modules/Payment/App/Listeners/ConfirmOrderOnPaymentSucceeded.php`)
processes synchronously and only logs on failure with no retry/atomic
settlement boundary. That requires a durable paid-order settlement
orchestration spanning Payment/Order, which is out of Wallet's module
boundary and is the recommended next step (treat as release-blocking).

**Location(s):**
- `Modules/Wallet/App/Services/WalletCheckoutService.php:277-398`
- `Modules/Order/App/Services/OrderService.php:279-323`

**Related code:**
- `Modules/Payment/App/Services/PaymentService.php:702-725`
- `Modules/Payment/App/Listeners/ConfirmOrderOnPaymentSucceeded.php:27-47`
- `Modules/Order/App/Services/OrderService.php:407-448`

**Related documentation:**
- `documentation/modules/wallet.md:185-204`

**Related specs:**
- `specs/061-wallet/spec.md:286-290`
- `specs/061-wallet/quickstart.md:149-162`

## Description

Payment is marked paid before Order synchronously captures Wallet tender. If Wallet capture fails, Order confirmation rolls back, but the Payment listener catches and suppresses the exception. No durable retry or guaranteed recovery case repairs the divergence.

## Evidence

Payment persists paid status and dispatches `PaymentSucceeded`. Its listener calls `confirmOrder()` and catches every throwable only to log it. `confirmOrder()` captures Wallet inside the Order transaction before setting the order to confirmed. Wallet opens recovery cases for only three selected state-conflict codes, excluding several possible failures.

## Expected behavior

A paid mixed-tender order must either complete Wallet capture and confirmation atomically at the orchestration boundary or enter a durable recovery workflow that blocks final processing and retries safely.

## Actual behavior

Provider and Payment can remain paid while Order remains pending and Wallet value remains held, with the successful webhook considered handled.

## Why it matters

The platform can charge external funds without producing a confirmed order, strand customer Wallet value, and omit durable evidence needed by support and finance.

## Root cause

Cross-module settlement is coordinated by a synchronous event listener whose catch-all handler converts financial failure into a log entry rather than a persisted saga/recovery state.

## Reproduction / Failure scenario

1. Create a mixed-tender order with an active Wallet hold.
2. Let the provider webhook mark the external Payment paid.
3. Cause Wallet capture to fail, for example with an expired hold or allocation conflict.
4. Order confirmation rolls back.
5. The listener logs and returns; Payment remains paid and Order remains pending.

## Suggested direction

Introduce a durable paid-order settlement orchestration state. Persist failure/retry evidence, make each tender step idempotent, and acknowledge provider success only after the order reaches confirmed or explicit recovery-required state.

## Tests required

- Wallet capture failure after provider success creates durable recovery state.
- Retrying completes exactly once without repeating external or Wallet movement.
- Order cannot remain silently pending with Payment paid.
- Expired hold, idempotency conflict, database failure, and dependency failure paths are covered.

## Affected modules

- Payment, Order, Inventory, GiftCard, Loyalty, and Webhook.

## Dependencies / Related findings

- `GAP-001-reconciliation-misses-authoritative-links-and-has-no-recovery-workflow.md`

## Recommendation

Treat this as a release-blocking settlement-saga defect.

## Acceptance criteria

- Every provider-paid mixed-tender order is confirmed or visibly recovery-required.
- Recovery is durable, retryable, tenant-scoped, and exactly once.
- No successful webhook path suppresses an unresolved Wallet capture failure.
