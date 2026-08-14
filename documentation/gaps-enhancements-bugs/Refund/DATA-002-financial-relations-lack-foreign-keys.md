# [DATA] Financial relations lack foreign keys

**Module:** Refund
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** fixed (2026-08-14)
**Confidence:** high

**Location(s):**
- `Modules/Refund/Database/migrations/2026_06_20_220000_create_refunds_table.php:11-30`
- `Modules/Refund/Database/migrations/2026_06_20_220100_create_refund_items_table.php:11-22`

**Related code:**
- `Modules/Refund/App/Models/Refund.php:65-82`
- `Modules/Refund/App/Models/RefundItem.php:30-38`

**Related documentation:**
- `documentation/modules/refund.md:89-96`
- `documentation/modules/refund.md:288-330`

**Related specs:**
- `specs/052-refund/data-model.md:25-51`

## Description

Refunds declare Eloquent relations to Payment and Order, and RefundItems to OrderItem, but the database enforces none of those three financial references.

## Evidence

The migrations create raw `payment_id`, `order_id`, and `order_item_id` columns. Currency, tenant, and refund references have foreign keys; the core order/payment/item references do not.

## Expected behavior

Financial ledger rows should have deliberate retention-safe referential integrity—normally restrictive FKs or an explicit archival/snapshot design.

## Actual behavior

Partial writes, manual operations, or source deletion can leave Refund headers/items whose relations return null while caches and audit rows remain.

## Why it matters

Provider reconciliation, customer/vendor visibility, tax credit notes, commission reversal, and support investigation all require these source facts.

## Root cause

“Soft reference” was chosen without a complete immutable snapshot/retention substitute.

## Reproduction / Failure scenario

1. Create a Refund and its items.
2. Remove the referenced Payment, Order, or OrderItem through a maintenance/manual path.
3. The database accepts orphaned Refund data.
4. service/resource consumers silently lose related financial context.

## Suggested direction

Choose explicit restrict/no-action FKs where source retention is mandatory. Where deletion must remain possible, persist sufficient immutable source snapshots and quarantine legacy orphans before adding constraints.

## Tests required

- Source rows cannot be removed while referenced, or archival preserves complete Refund facts.
- Existing orphan detection reports every broken relation.
- Tenant and currency consistency is verified across linked rows.

## Dependencies / Related findings

- `DATA-001-refunds-do-not-identify-their-source-decision.md`
- `AUTH-001-vendor-scope-depends-on-mutable-products.md`

## Recommendation

Define and enforce a financial retention policy instead of unconstrained soft references.

## Acceptance criteria

- Refund, Payment, Order, and OrderItem relations cannot silently orphan.
- Deletion behavior is explicit, reversible where required, and audit-safe.
- Migration rollout handles existing inconsistent rows safely.

## Resolution (2026-08-14)

Added explicit `restrictOnDelete()` foreign keys: `refunds.payment_id` →
`payments` (nullable, still FK-checked when set), `refunds.order_id` →
`orders`, `refund_items.order_item_id` → `order_items` (its supporting
index already existed). Removing a Payment/Order/OrderItem still referenced
by a Refund/RefundItem now fails at the database instead of silently
orphaning the financial row. See
[Modules/Refund/Database/migrations/2026_08_14_221100_add_foreign_keys_to_refunds_and_refund_items.php](../../../Modules/Refund/Database/migrations/2026_08_14_221100_add_foreign_keys_to_refunds_and_refund_items.php).
No pre-existing orphan quarantine was run as part of this pass — if the live
database already has orphaned rows, this migration will fail to apply and
those rows need remediation first.
