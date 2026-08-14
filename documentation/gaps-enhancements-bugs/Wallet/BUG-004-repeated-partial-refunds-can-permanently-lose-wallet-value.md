# [BUG] Repeated partial refunds can permanently lose Wallet value

**Module:** Wallet
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** fixed (2026-08-14)
**Confidence:** high

**Resolution:** `WalletRefundService::applySuccessfulRefund()` now derives
restoration from a deterministic cumulative target — `allocated_amount ×
(cumulative_line_refunded / original_line)`, clamped to `allocated_amount`
— and restores only the delta since the allocation's current
`restored_amount`, instead of truncating each event's isolated proportional
share to two decimals. The cumulative refunded total is sourced from
`order_items.refunded_amount`, the authoritative cache Refund already
maintains. Because each step targets the same monotonic cumulative value,
the sum across any partitioning of partial refunds now equals the
single-refund result, and the final event that completes a line
automatically absorbs any prior sub-cent residual.
`Modules/Wallet/App/Listeners/ApplySuccessfulWalletRefund.php` now passes
`cumulative_line_refunded_amount` through the DTO.

**Location(s):**
- `Modules/Wallet/App/Services/WalletRefundService.php:54-110`

**Related code:**
- `Modules/Wallet/App/Listeners/ApplySuccessfulWalletRefund.php:42-71`

**Related documentation:**
- `documentation/modules/wallet.md:200-204`

**Related specs:**
- `specs/061-wallet/spec.md:273-277`
- `specs/061-wallet/quickstart.md:164-175`

## Description

Each partial refund independently truncates its proportional Wallet share to two decimals. The algorithm never assigns accumulated rounding residual to the final refund or derives the target from cumulative refunded value.

## Evidence

The service computes `allocated_amount × (lineRefund / originalLine)` and calls `bcmul(..., 2)` for each event. Values below one cent become `0.00`; only positive results update restoration headroom.

## Expected behavior

Cumulative partial refunds should restore the same total as an equivalent single refund, bounded by the original allocation, with deterministic remainder absorption.

## Actual behavior

Many small partial refunds can each round to zero or lose fractions, leaving an unrestored balance even after the line is fully refunded.

## Why it matters

Customers can permanently lose store credit and finance cannot reconcile Refund totals to Wallet restoration.

## Root cause

Rounding is performed per event rather than against cumulative authoritative refunded and restored totals.

## Reproduction / Failure scenario

1. Allocate `0.01` of Wallet value to a high-value/high-quantity line.
2. Process several small successful partial refunds.
3. Each proportional share truncates below `0.01` and posts no credit.
4. Complete the line refund through repeated events.
5. Allocation headroom remains unrestored.

## Suggested direction

Calculate the cumulative target restoration from authoritative cumulative refunded value, subtract already restored value, and assign the final residual deterministically when eligibility is exhausted.

## Tests required

- Many partial refunds equal one full refund.
- Sub-cent intermediate shares are recovered on the final refund.
- Restoration never exceeds allocated headroom.
- Replay does not consume residual twice.

## Affected modules

- Refund and Order.

## Dependencies / Related findings

- `BUG-003-tax-is-counted-twice-in-wallet-allocation-and-restoration.md`
- `BUG-001-mixed-tender-wallet-destination-refunds-overcredit-customers.md`

## Recommendation

Base restoration on cumulative line state, not isolated event proportions.

## Acceptance criteria

- Partial-refund partitioning does not change the final restored amount.
- Final eligible restoration consumes all remaining Wallet headroom exactly once.
- All calculations remain decimal-string/bcmath based.
