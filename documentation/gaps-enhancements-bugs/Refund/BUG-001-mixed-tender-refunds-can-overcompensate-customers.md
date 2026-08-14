# [BUG] Mixed-tender refunds can overcompensate customers

**Module:** Refund
**Category:** bug
**Severity:** critical
**Priority:** P0
**Status:** open — deferred to spec-kit pipeline (reviewed 2026-08-14; requires a persisted per-tender allocation model, not a contained refactor)
**Confidence:** high

**Location(s):**
- `Modules/Refund/App/Services/RefundService.php:369-423`
- `Modules/Refund/App/Services/RefundService.php:565-615`
- `Modules/Refund/App/Services/RefundService.php:766-845`

**Related code:**
- `Modules/Order/App/Services/CheckoutService.php:382-400`
- `Modules/Order/App/Services/CheckoutService.php:428-471`
- `Modules/GiftCard/App/Services/GiftCardService.php:119-133`
- `Modules/Wallet/App/Services/WalletRefundService.php:41-166`

**Related documentation:**
- `documentation/modules/gift-card.md:108-110`
- `documentation/modules/wallet.md:200-204`
- `documentation/Feature Business Requirements/wallet-business-requirements-and-implementation-plan.md:283-299`

**Related specs:**
- `specs/059-gift-card/spec.md:75-86`
- `specs/061-wallet/spec.md:271-284`
- `specs/061-wallet/plan.md:199-210`

## Description

Refund approves one amount but allocates all of it only against external/manual Payment rows. On success it also restores original GiftCard and Wallet tender, and a Wallet destination credits the full Refund amount again. The effects are not partitioned into original GiftCard, original Wallet, gateway/manual, and destination-credit shares.

## Evidence

Checkout persists `gift_card_total`, `wallet_total`, and only the remaining `external_payment_due` as separate tender facts. Refund selects only Payment rows for headroom and creates each Refund header for that Payment allocation. Online success then passes the full header amount to GiftCard restoration. The queued Wallet consumer independently restores a proportional Wallet-funded share and, for Wallet destination, posts the full header amount as a second credit.

## Expected behavior

The approved refund total should be partitioned deterministically across original tenders. Original GiftCard and Wallet restoration plus gateway/manual refund or Wallet destination credit must sum to, and never exceed, that total.

## Actual behavior

A mixed-tender refund can send the whole Refund amount through the gateway and additionally restore GiftCard/Wallet value. A Wallet-destination refund can restore original Wallet tender and credit the whole Refund amount again.

## Why it matters

The buyer can receive more value than the authorized refund, creating direct monetary loss, incorrect liabilities, commission/payout drift, and irreconcilable order/refund totals.

## Root cause

Refund's data model and event payload have one undifferentiated amount and no persisted per-tender allocation. Later GiftCard/Wallet integrations were attached as additive effects without changing the original Payment-only allocation algorithm.

## Reproduction / Failure scenario

1. Place a `100.00` order using `20.00` GiftCard or Wallet and `80.00` external payment.
2. Approve a `50.00` partial refund for affected lines.
3. Refund allocates `50.00` to the Payment leg and the gateway returns that value.
4. Refund success also restores eligible original tender; a Wallet destination can additionally credit `50.00`.
5. Total customer compensation exceeds the approved `50.00`.

## Suggested direction

Persist an immutable refund-tender allocation per source/destination and line. Send only each original tender's bounded share to its restoration port and only the remaining gateway/manual share to the provider or Wallet destination. Include allocation identity in the producer event/DTO.

## Tests required

- Mixed GiftCard + Wallet + gateway partial refund effects sum exactly to the approved amount.
- Wallet destination credits only the gateway/manual remainder after original-tender restoration.
- Replays reuse every tender effect without adding value.
- Multiple refund legs never consume the same original-tender headroom.

## Affected modules

- Payment, Order, GiftCard, Wallet, Loyalty, Commission, SettlementPayout, and OrderReturn.

## Dependencies / Related findings

- `DATA-001-refunds-do-not-identify-their-source-decision.md`
- `TEST-001-refund-tests-encode-stale-and-incomplete-contracts.md`
- `../Payment/BUG-012-paymob-refunds-drop-idempotency.md`

## Recommendation

Stop mixed-tender refund execution until one authoritative allocation plan controls all financial effects.

## Acceptance criteria

- Every successful refund has persisted tender allocations whose sum equals its approved total.
- Gateway/manual movement plus GiftCard/Wallet restoration and destination credit never exceeds that total.
- Refund, order, tender ledgers, commission, and payout projections reconcile from the same allocations.
