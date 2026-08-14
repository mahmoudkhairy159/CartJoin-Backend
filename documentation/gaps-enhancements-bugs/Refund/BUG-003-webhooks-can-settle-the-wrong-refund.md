# [BUG] Webhooks can settle the wrong refund

**Module:** Refund
**Category:** bug
**Severity:** critical
**Priority:** P0
**Status:** open — deferred to spec-kit pipeline (reviewed 2026-08-14; requires a required/unique provider correlation and Payment-side integration changes)
**Confidence:** high

**Location(s):**
- `Modules/Refund/App/Repositories/RefundRepository.php:173-183`
- `Modules/Payment/App/Services/PaymentService.php:600-626`
- `Modules/Payment/App/Services/PaymentService.php:658-699`

**Related code:**
- `Modules/Refund/Database/migrations/2026_06_20_220000_create_refunds_table.php:13-29`
- `Modules/Refund/App/Services/RefundService.php:766-803`

**Related documentation:**
- `documentation/business-rules.md:111-119`
- `documentation/workflows/payment-flow.md:156-191`

**Related specs:**
- `specs/052-refund/spec.md:108-133`
- `specs/052-refund/research.md:50-74`

## Description

Refund webhook handoff falls back from an unmatched provider refund reference to the newest pending Refund on the Payment. If no pending row remains, the callback falls through to Payment's generic status transition and bypasses the Refund ledger entirely.

## Evidence

`findPendingByPayment()` returns `latest('id')` when no reference is supplied. Payment first tries the callback reference, then intentionally retries without it on no match. Refund `provider_refund_id` has no index or uniqueness constraint. When both lookups fail, Payment applies generic refunded/failed transitions even though Refund declares its ledger/cache recomputation authoritative.

## Expected behavior

A refund callback must resolve exactly one Refund using an immutable provider/local correlation. Unknown, ambiguous, duplicate, or mismatched references must be quarantined for reconciliation without changing financial state.

## Actual behavior

A callback for Refund A can mark newer Refund B succeeded/failed. Duplicate or unmatched callbacks can update Payment/Order caches outside Refund's ledger.

## Why it matters

Wrong lines, vendors, tax, commission, tender restorations, and return cases can be finalized while the real refund remains pending. Financial ledgers cease to reconcile to provider transactions.

## Root cause

The schema lacks a durable unique provider correlation, and integration code prioritizes “some pending refund” availability over exact attribution.

## Reproduction / Failure scenario

1. Create two pending refunds on one Payment.
2. Send a valid callback whose provider reference belongs to the older row but is missing/mismatched locally.
3. The exact lookup fails; fallback chooses the newest pending row.
4. Refund B becomes terminal and runs cascades for B's items; Refund A remains pending.

## Suggested direction

Persist a required provider correlation before accepting callbacks where the provider supports it, enforce a scoped unique constraint, and remove latest-pending fallback. Quarantine unresolved callbacks. Generic Payment transitions must never handle a Refund-owned event when Refund is enabled.

## Tests required

- Two pending refunds on one Payment are resolved only by exact reference.
- Unknown/mismatched references transition no row and create reconciliation work.
- Duplicate callbacks do not bypass Refund caches or regress Payment/Order state.
- Provider reference uniqueness is database-enforced at the correct scope.

## Affected modules

- Payment, Order, GiftCard, Wallet, Loyalty, Commission, SettlementPayout, OrderReturn, and Webhook.

## Dependencies / Related findings

- `BUG-006-pending-refunds-have-no-recovery-path.md`
- `../Payment/BUG-004-webhook-processing-is-not-atomic-or-retry-safe.md`
- `../Payment/BUG-002-late-webhooks-can-regress-paid-orders.md`

## Recommendation

Reject heuristic webhook attribution at the financial boundary.

## Acceptance criteria

- Every provider callback maps to exactly one Refund or a quarantine case.
- No callback can fall through to a competing Payment-level refund transition.
- Refund and Payment projections remain reproducible from the same ledger after duplicates and out-of-order delivery.
