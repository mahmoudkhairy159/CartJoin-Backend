# [BUG] Late webhooks can regress paid orders

**Module:** Payment
**Category:** bug
**Severity:** critical
**Priority:** P0
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Services/PaymentService.php:600-632`
- `Modules/Payment/App/Services/PaymentService.php:702-746`
- `Modules/Payment/App/Services/PaymentService.php:781-799`
- `Modules/Order/App/Services/OrderService.php:330-342`

**Related code:**
- `Modules/Wallet/App/Listeners/ReleaseWalletOnPaymentFailed.php:30-45`
- `Modules/Payment/App/Enums/PaymentStatus.php`

**Related documentation:**
- `documentation/business-rules.md:79-83`
- `documentation/planning/06-cart-checkout-order.md:133-138`

**Related specs:**
- `specs/051-payment/spec.md:110-123`

## Description

Webhook transitions contain no allowed-transition or terminal-state guard. A `failed` or `cancelled` callback always overwrites the Payment and Order payment status even after `paid`, refunded, confirmed, processing, shipped, or delivered state. The failure event then activates wallet release and, once Payment's listener is registered, Order cancellation logic.

## Evidence

`processWebhookStatus()` dispatches solely on incoming status. `transitionToFailed()` and `transitionToCancelled()` perform unconditional writes. There is no row lock, current-state comparison, or rejection of stale provider events.

## Expected behavior

Paid/refunded payment states and fulfilled Order states are terminal against late failure/cancellation callbacks. Corrections must use an explicit refund/chargeback/reconciliation workflow.

## Actual behavior

Arrival order determines truth: a late failure can replace a valid paid state and release reserved/internal tender value.

## Why it matters

An out-of-order provider delivery can cancel a legitimately paid order, release store credit, and contradict goods already being fulfilled or shipped.

## Root cause

State changes are raw assignments rather than a guarded, locked state machine.

## Reproduction / Failure scenario

1. Process a success callback; Payment becomes paid.
2. Process an older failure/cancellation callback for the same payment.
3. Payment and Order payment status become failed and failure consumers run.

## Suggested direction

Define allowed transitions, lock the Payment row, reject stale/regressive events, and route post-capture reversals through Refund/chargeback reconciliation.

## Tests required

- Paid/refunded payments ignore late failed/cancelled callbacks.
- Pending payments still accept valid failure.
- Concurrent success/failure processing produces one legal terminal state.
- Shipped/delivered orders cannot be cancelled by a payment callback.

## Affected modules

- Order, Wallet, GiftCard, Loyalty, Inventory, Refund, Shipping, and Webhook.

## Dependencies / Related findings

- `BUG-004-webhook-processing-is-not-atomic-or-retry-safe.md`

## Recommendation

Fix immediately — this can reverse financial and fulfilment truth after capture.

## Acceptance criteria

- Every webhook transition is validated against the locked current state.
- Stale/regressive callbacks are audited as no-ops.
- Post-capture reversals use an explicit financial correction workflow.

## Resolution (2026-08-14)

`PaymentService::isTerminal()` now guards `transitionToPaid/Failed/Refunded/Cancelled` against overwriting `PAID`/`REFUNDED`/`PARTIAL_REFUND` — a stale/regressive webhook logs and no-ops instead of mutating state. `transitionToRefunded` additionally requires the payment to already be `PAID`/`PARTIAL_REFUND`. Row locking for the transition itself is covered by BUG-004's fix in `processWebhookEvent`. Reversal after capture still has no dedicated chargeback/correction workflow beyond Refund's existing flow — out of scope here.
