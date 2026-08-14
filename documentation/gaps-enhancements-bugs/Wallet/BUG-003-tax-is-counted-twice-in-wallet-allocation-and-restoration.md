# [BUG] Tax is counted twice in Wallet allocation and restoration

**Module:** Wallet
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** fixed (2026-08-14)
**Confidence:** high

**Resolution:** Both double-counting sites now use `order_items.line_total`
directly (already tax-inclusive per `Refund\App\Services\RefundService`'s
documented contract) instead of adding `tax_amount × quantity` on top:
`OrderService::captureWalletTender()` and
`ApplySuccessfulWalletRefund::handle()`'s `original_line_amount` mapping.
`WalletRefundService`'s own `net_amount + tax_amount` sum for the refunded
line share was left unchanged — `refund_items.amount` is genuinely
tax-exclusive with `tax_amount` additive, per `RefundService`'s own internal
convention, so that addition was already correct.

**Location(s):**
- `Modules/Wallet/App/Listeners/ApplySuccessfulWalletRefund.php:42-57`
- `Modules/Wallet/App/Services/WalletRefundService.php:65-77`

**Related code:**
- `Modules/Order/App/Services/OrderService.php:413-428`

**Related documentation:**
- `documentation/modules/wallet.md:195-204`

**Related specs:**
- `specs/061-wallet/spec.md:265-277`

## Description

Order capture and Refund restoration both add tax to `order_items.line_total`, even though the authoritative Order/Refund contract treats line total as tax-inclusive. This inflates allocation weights and the refund denominator.

## Evidence

Order maps each Wallet allocation line as `line_total + tax_amount × quantity`. The Refund listener constructs `original_line_amount` with the same addition. Wallet then divides the refunded line value by that inflated original amount before restoring its captured share.

## Expected behavior

Allocation and restoration must use one canonical tax-inclusive line total exactly once.

## Actual behavior

Taxed lines receive distorted Wallet funding weights and later restore too little Wallet value, especially when lines have different tax rates.

## Why it matters

The defect changes customer balances and vendor/item attribution, creating refund underpayment and downstream settlement drift.

## Root cause

The Wallet integration boundary lacks a canonical monetary-line DTO and independently reconstructs totals from fields with misunderstood tax semantics.

## Reproduction / Failure scenario

1. Create two order lines with different tax amounts.
2. Capture one Wallet total across them.
3. Observe allocations calculated from line total plus tax again.
4. Refund a taxed line.
5. Observe the restored share calculated with an inflated original-line denominator.

## Suggested direction

Define and reuse a canonical tax-inclusive allocation basis from Order. Do not reconstruct monetary semantics in Wallet listeners.

## Tests required

- Taxed and untaxed lines allocate from canonical totals.
- Differing tax rates do not distort Wallet shares.
- Full refund restores the full original Wallet allocation.
- Order-to-Wallet integration tests use real persisted order-item fields.

## Affected modules

- Order and Refund.

## Dependencies / Related findings

- `BUG-004-repeated-partial-refunds-can-permanently-lose-wallet-value.md`

## Recommendation

Correct the shared line-value contract before relying on Wallet allocation data for refunds or settlement.

## Acceptance criteria

- Tax is represented exactly once in capture and refund calculations.
- Per-line allocations sum exactly to captured Wallet tender.
- Full eligible refunds restore each line's complete Wallet-funded share.
