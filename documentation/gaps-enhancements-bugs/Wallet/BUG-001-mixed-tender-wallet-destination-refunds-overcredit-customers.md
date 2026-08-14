# [BUG] Mixed-tender Wallet-destination refunds overcredit customers

**Module:** Wallet
**Category:** bug
**Severity:** critical
**Priority:** P0
**Status:** fixed (2026-08-14)
**Confidence:** high

**Resolution:** `WalletRefundService::applySuccessfulRefund()` now computes the
Wallet destination credit as `successfulTotal − restored` (the amount
already restored from the original Wallet-funded share in step 1), instead
of crediting the full `successfulTotal` a second time. Restoration and
destination credit are now disjoint and sum exactly to the approved refund
in the happy path. See `Modules/Wallet/App/Services/WalletRefundService.php`.
Note: if step-1 restoration for one item fails and opens a recovery case
(partial-item failure), the destination credit still nets against whatever
was actually restored — this is a strict improvement over the prior
unconditional double-credit, but a fully authoritative per-tender refund
allocation (as the original "Suggested direction" describes) would still
require Refund to publish disaggregated tender data, which is out of this
module's boundary.

**Location(s):**
- `Modules/Wallet/App/Services/WalletRefundService.php:48-166`
- `Modules/Wallet/App/DTOs/Refund/SuccessfulWalletRefundData.php:14-26`

**Related code:**
- `Modules/Wallet/App/Listeners/ApplySuccessfulWalletRefund.php:42-71`
- `Modules/Refund/App/Services/RefundService.php:369-423`

**Related documentation:**
- `documentation/modules/wallet.md:200-204`

**Related specs:**
- `specs/061-wallet/spec.md:273-284`
- `specs/061-wallet/quickstart.md:164-177`

## Description

Wallet restores the original Wallet-funded share and independently credits the Refund header's entire successful total when the destination is Wallet. The event DTO carries only one undifferentiated total, so Wallet cannot isolate value originally paid through another tender.

## Evidence

The service first restores allocation-backed Wallet value per item. It then posts a separate destination credit for `successfulTotal`. The DTO contains no gateway/manual remainder or persisted per-tender allocation, although the specification limits destination credit to value originally paid through another tender.

## Expected behavior

Original Wallet restoration and new Wallet destination credit must be disjoint effects whose sum, together with any gateway/manual movement, never exceeds the approved refund.

## Actual behavior

A mixed-tender Wallet-destination refund can restore original Wallet value and then credit the full Refund total again.

## Why it matters

Customers can receive more value than authorized, directly increasing tenant liability and desynchronizing Refund, Payment, Order, Wallet, commission, and payout records.

## Root cause

Refund publishes one total rather than an immutable tender allocation, and Wallet treats restoration and destination credit as additive independent flows.

## Reproduction / Failure scenario

1. Capture a `20.00` Wallet share and `80.00` external share for an order.
2. Approve a `50.00` refund to Wallet for affected lines.
3. Wallet restores the proportional original Wallet allocation.
4. Wallet also credits the full `50.00` destination amount.
5. Total compensation exceeds the authorized refund.

## Suggested direction

Persist and publish per-tender refund allocations. Pass only the non-Wallet source share to the destination-credit operation and enforce that all effects sum exactly to the approved total.

## Tests required

- Mixed Wallet + gateway refunds conserve the approved total.
- Wallet destination credits only the non-Wallet source share.
- Duplicate Refund success delivery adds no value.
- Multiple partial refunds cannot reuse tender headroom.

## Affected modules

- Refund, Payment, Order, Commission, and SettlementPayout.

## Dependencies / Related findings

- `../Refund/BUG-001-mixed-tender-refunds-can-overcompensate-customers.md`
- `BUG-004-repeated-partial-refunds-can-permanently-lose-wallet-value.md`

## Recommendation

Block mixed-tender Wallet-destination refunds until one authoritative tender allocation controls every financial effect.

## Acceptance criteria

- Every refund persists immutable tender allocations.
- Original-tender restoration plus destination/gateway movement equals the approved amount exactly.
- Replays return prior effects without increasing Wallet liability.
