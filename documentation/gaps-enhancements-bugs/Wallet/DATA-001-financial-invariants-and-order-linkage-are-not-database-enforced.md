# [DATA] Financial invariants and order linkage are not database-enforced

**Module:** Wallet
**Category:** data
**Severity:** high
**Priority:** P1
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Wallet/Database/migrations/2026_08_06_293020_normalize_wallet_ledger_entries_table.php:100-143`
- `Modules/Wallet/Database/migrations/2026_08_06_293030_normalize_wallet_holds_table.php:89-133`
- `Modules/Wallet/Database/migrations/2026_08_06_293050_create_order_wallet_payments_table.php:16-55`
- `Modules/Wallet/Database/migrations/2026_08_06_293060_create_order_wallet_payment_allocations_table.php:17-38`

**Related code:**
- `Modules/Wallet/App/Services/WalletLedgerService.php:38-145`

**Related documentation:**
- `documentation/database.md`

**Related specs:**
- `specs/061-wallet/data-model.md:103-110`
- `specs/061-wallet/data-model.md:148-156`
- `specs/061-wallet/data-model.md:187-236`

## Description

Wallet migrations implement identity uniques and many retention-safe foreign keys but omit the specified financial check constraints. `order_wallet_payments.order_id` also has no restrict foreign key to Orders.

## Evidence

The data model requires positive ledger/hold/allocation values, nonnegative balances, capture/restoration headroom, and tender equations. The migrations define decimal columns and indexes without checks. The payment table declares `order_id` as an unsigned bigint but creates no order foreign key.

## Expected behavior

The database should reject impossible financial rows and retain a valid required link from each Wallet payment to its order.

## Actual behavior

Raw writes, maintenance scripts, migration defects, or future code paths can persist negative/over-restored/internally inconsistent values or orphan order-payment references.

## Why it matters

Application-only guards are insufficient for a shared financial ledger with multiple jobs and integration writers; corruption may survive until incomplete reconciliation notices it.

## Root cause

The implementation translated the data model's indexes and uniques but not its check constraints or required order relationship.

## Reproduction / Failure scenario

1. Insert an allocation with `restored_amount > allocated_amount` through a raw query.
2. Or insert an order Wallet payment referencing a nonexistent order.
3. The database accepts the row.
4. Reporting and refund headroom operate on invalid authority data.

## Suggested direction

Add cross-database-compatible checks where supported, migration preflight for existing rows, and the documented restrict order FK. Retain application validation as defence in depth.

## Tests required

- Database rejects negative and zero-forbidden financial amounts.
- Database rejects capture/restoration values above headroom.
- Order-payment rows require an existing order and restrict deletion.
- Migration preflight reports existing violations safely.

## Affected modules

- Order, Refund, Reports, and SettlementPayout.

## Dependencies / Related findings

- `GAP-001-reconciliation-misses-authoritative-links-and-has-no-recovery-workflow.md`

## Recommendation

Enforce ledger and tender invariants at both service and database boundaries.

## Acceptance criteria

- All authoritative data-model checks are represented or explicitly documented with equivalent enforcement.
- `order_wallet_payments.order_id` has a retention-safe required relationship.
- Existing data is preflighted before constraints are enabled.
