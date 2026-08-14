# [BUG] Webhook processing is not atomic or retry-safe

**Module:** Payment
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** partially-fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Services/PaymentService.php:456-470`
- `Modules/Payment/App/Services/PaymentService.php:702-746`
- `Modules/Payment/App/Listeners/ConfirmOrderOnPaymentSucceeded.php:27-47`
- `Modules/Payment/App/Listeners/FailOrderOnPaymentFailed.php:26-46`

**Related code:**
- `Modules/Payment/App/Jobs/ProcessPaymentWebhookJob.php:27-65`
- `Modules/Payment/App/Repositories/PaymentEventRepository.php:28-38`

**Related documentation:**
- `documentation/workflows/payment-flow.md:104-112`

**Related specs:**
- `specs/051-payment/spec.md:125-134`

## Description

The job changes Payment, Order, and intent rows, dispatches domain events, and only then marks the event processed, without a transaction, event-row lock, or processed guard. A crash after any partial write leaves the event retryable; retry repeats writes and domain events. The intended Order listeners also catch and suppress every reconciliation failure, which would allow the event to be marked processed despite failed fulfilment.

## Evidence

`processWebhookEvent()` is three unguarded statements. Transition helpers update several records and dispatch synchronously. Neither the job nor repository locks/checks the PaymentEvent before processing.

## Expected behavior

One verified event produces one atomic local transition and one durable downstream workflow, or remains safely retryable without duplicate side effects.

## Actual behavior

Partial failure can leave Payment/Order/intent disagreeing; retry can redispatch success/failure; suppressed Order errors appear successful and close the event.

## Why it matters

This creates paid-but-unconfirmed orders, duplicate downstream work, and unrecoverable events in a money path.

## Root cause

Event-state idempotency covers ingestion only, not the queued state-transition transaction.

## Reproduction / Failure scenario

1. Let the job update Payment to paid.
2. Throw before `markProcessed()` or inside a downstream consumer.
3. Retry processes the same event and emits domain effects again, or the listener suppresses the error and the event closes incorrectly.

## Suggested direction

Lock the event/Payment rows, short-circuit processed events, apply local state changes transactionally, and use an after-commit outbox/idempotent consumers for cross-module effects. Do not swallow reconciliation failures without a durable retry incident.

## Tests required

- Failure after each write leaves a recoverable, consistent state.
- Retrying one event emits each downstream effect at most once.
- A reconciliation failure does not mark the event successfully processed.
- Two workers cannot process the same event concurrently.

## Affected modules

- Order, Inventory, Wallet, GiftCard, Loyalty, Refund, and Webhook.

## Dependencies / Related findings

- `BUG-001-order-reconciliation-listeners-are-not-registered.md`
- `BUG-002-late-webhooks-can-regress-paid-orders.md`

## Recommendation

Fix before production — queue retries must not corrupt or duplicate payment reconciliation.

## Acceptance criteria

- Processing is locked, transactional, and idempotent at the event level.
- Downstream failures remain durably visible and retryable.
- A processed event cannot redispatch state changes.

## Resolution (2026-08-14)

`PaymentService::processWebhookEvent()` now runs inside `DB::transaction()`, locks the `PaymentEvent` row (`findByIdForUpdate`) and short-circuits if already `processed`, then locks the `Payment` row before transitioning. Domain events (`PaymentSucceeded`/`PaymentFailed`) are now dispatched via `DB::afterCommit()` instead of synchronously mid-transaction. Not addressed: `ConfirmOrderOnPaymentSucceeded`/`FailOrderOnPaymentFailed` still catch-and-log reconciliation failures without a durable retry/incident record — that requires the reconciliation surface tracked in `GAP-002`.
