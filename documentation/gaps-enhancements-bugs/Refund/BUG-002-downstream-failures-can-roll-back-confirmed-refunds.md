# [BUG] Downstream failures can roll back confirmed refunds

**Module:** Refund
**Category:** bug
**Severity:** critical
**Priority:** P0
**Status:** open — deferred to spec-kit pipeline (reviewed 2026-08-14; requires moving Commission/GiftCard cascades to an after-commit, durable-retry design)
**Confidence:** high

**Location(s):**
- `Modules/Refund/App/Services/RefundService.php:728-803`
- `Modules/Refund/App/Services/RefundService.php:1059-1069`

**Related code:**
- `Modules/Commission/App/Ports/RefundClawbackHandler.php:15-35`
- `Modules/Commission/App/Actions/ReverseCommissionAction.php:37-70`
- `Modules/GiftCard/App/Services/GiftCardService.php:119-133`

**Related documentation:**
- `documentation/business-rules.md:117-119`
- `documentation/workflows/payment-flow.md:189-191`
- `documentation/modules/refund.md:201-207`

**Related specs:**
- `specs/052-refund/spec.md:228-243`

## Description

Provider-confirmed and manually settled terminal transitions execute synchronous Commission and GiftCard cascades inside the same database transaction. A real downstream exception rolls the Refund status, history, events, and caches back even though external or out-of-band money has already moved.

## Evidence

`markSucceeded()` locks the Refund and enters `DB::transaction()`, writes SUCCEEDED state, then synchronously calls Commission and GiftCard before commit. `settle()` likewise invokes Commission before commit. Refund catches only an unbound Commission port; implemented handler/database failures propagate. GiftCard restoration is unguarded. This directly contradicts REQ-052-009's explicit non-atomic boundary.

## Expected behavior

Once provider/manual authority confirms movement, Refund's terminal financial fact must commit independently. Downstream adjustments should run after commit with idempotent retry and reconciliation on failure.

## Actual behavior

A Commission or GiftCard failure aborts the terminal transition. The provider/manual world says refunded while the application still says pending/manual_pending.

## Why it matters

Operators may repeat an out-of-band settlement, webhooks retry indefinitely, headroom remains incorrectly reserved, and downstream ledgers disagree with provider truth.

## Root cause

The implementation applied the deliberate open transaction boundary only around initial gateway dispatch, not around webhook/manual confirmation and its growing downstream cascade.

## Reproduction / Failure scenario

1. Let a gateway issue the refund and send a valid success callback.
2. Force Commission reversal or GiftCard restoration to throw a non-binding exception.
3. `markSucceeded()` rolls back its transaction.
4. Provider funds have moved, but Refund remains PENDING and local caches/history show no committed success.

## Suggested direction

Commit Refund status/history/cache authority first, then enqueue or after-commit dispatch independent idempotent Commission/GiftCard/Wallet/Loyalty work. Open a durable reconciliation case for any failed effect; do not revert the authoritative refund fact.

## Tests required

- Commission failure after provider confirmation leaves Refund SUCCEEDED and creates a retryable incident.
- GiftCard failure cannot roll back provider-confirmed status.
- Manual settlement failure cannot invite a second out-of-band payment.
- Replaying each downstream effect remains exactly once.

## Affected modules

- Payment, Commission, GiftCard, Wallet, Loyalty, SettlementPayout, and Webhook.

## Dependencies / Related findings

- `BUG-006-pending-refunds-have-no-recovery-path.md`
- `GAP-002-finance-operations-and-reconciliation-are-missing.md`

## Recommendation

Correct the commit boundary before enabling unattended refund processing.

## Acceptance criteria

- External/manual confirmation commits Refund truth regardless of downstream consumer availability.
- Failed downstream effects are durable, visible, retryable, and idempotent.
- No retry can move customer money twice.
