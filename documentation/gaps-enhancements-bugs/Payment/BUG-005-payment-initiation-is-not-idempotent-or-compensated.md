# [BUG] Payment initiation is not idempotent or compensated

**Module:** Payment
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** partially-fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Http/Controllers/User/PaymentController.php:94-116`
- `Modules/Payment/App/Services/PaymentService.php:60-125`
- `Modules/Payment/App/Services/PaymentService.php:487-530`
- `Modules/Order/App/Services/CheckoutService.php:72-128`

**Related code:**
- `Modules/Order/App/Services/CheckoutService.php:491-507`
- `Modules/Payment/App/Gateways/PaymobGateway.php:39-92`

**Related documentation:**
- `documentation/api-reference.md:831-836`
- `documentation/business-requirements/customer.md:54-61`

**Related specs:**
- `specs/051-payment/spec.md:99-108`

## Description

The standalone pay endpoint accepts no idempotency key and Payment does not validate Order lifecycle or existing attempts. Every call creates another intent and provider order. During checkout the same provider call runs inside Order's database transaction; a provider-side success followed by local failure/rollback has no compensation or durable attempt record.

## Evidence

- `POST /orders/{order}/pay` passes only Order and provider.
- `initiate()` performs no paid/cancelled/order-state/existing-attempt check.
- Intent creation, provider HTTP calls, payment creation, and Order update are not a Payment-owned transaction/outbox.
- Checkout invokes the provider while holding its order/cart/inventory transaction.

## Expected behavior

One logical payment attempt has a stable idempotency key, legal Order state, durable lifecycle, and safe recovery from uncertain provider/local outcomes.

## Actual behavior

Retries/concurrent clicks can create multiple chargeable Paymob intents; provider latency holds DB locks; partial failure can leave an external intent with no local Payment.

## Why it matters

Customers may be charged twice or receive unusable redirects, while operations cannot reconcile orphan provider attempts.

## Root cause

Payment initiation is modeled as inline CRUD rather than an idempotent external-side-effect workflow.

## Reproduction / Failure scenario

1. Call the pay endpoint twice concurrently for the same order.
2. Both calls create intents and call Paymob.
3. Two provider checkout URLs/payments exist; no constraint selects one authoritative attempt.

## Suggested direction

Require/derive a payment-attempt key, lock/validate Order state, persist the attempt before the provider call, and use an outbox/recovery/compensation design outside long-held checkout locks.

## Tests required

- Same attempt key returns one provider/local attempt.
- Paid, cancelled, shipped, and refunded orders reject new payment initiation.
- Concurrent pay calls cannot create two active attempts.
- Provider success plus local failure remains reconcilable.

## Affected modules

- Order and Paymob/any future online gateway.

## Dependencies / Related findings

- `DATA-001-zero-total-settlement-races.md`

## Recommendation

Fix before production — repeated customer requests can produce duplicate external payment attempts.

## Acceptance criteria

- Payment attempts are idempotent and state-guarded.
- Provider calls occur outside unsafe long-held DB transactions.
- Every uncertain provider outcome has a durable reconciliation path.

## Resolution (2026-08-14)

`PaymentService::initiate()` now rejects orders whose `payment_status` is already `PAID`/`REFUNDED`/`PARTIAL_REFUND`, and serializes initiation per order with `Cache::lock("payment:initiate:{order_id}")` (released before/without holding a DB transaction across the provider HTTP call). Inside the lock, a still-open `PENDING`/`AWAITING_CONFIRMATION`/`PENDING_APPROVAL` Payment for the order short-circuits with an explicit "already in progress" error instead of spawning a second provider intent. Not addressed: this is a mutual-exclusion guard, not a true client-supplied idempotency-key/outbox design — a caller who legitimately wants to retry after a failed attempt has no dedicated resume path, and Checkout's own inline provider call inside its DB transaction (`CheckoutService.php:72-128`) is unchanged. A full idempotency-key + outbox redesign is a larger follow-up.
