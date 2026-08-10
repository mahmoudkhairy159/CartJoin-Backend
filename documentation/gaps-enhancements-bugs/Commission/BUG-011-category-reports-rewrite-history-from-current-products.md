# [BUG] Category reports rewrite history from current products

**Module:** Commission
**Category:** bug
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Queries/CommissionByCategoryQuery.php:17-39`

**Related code:**
- `Modules/Commission/Database/migrations/2026_08_05_260100_extend_order_item_commissions_table.php:17-35`

**Related specs:**
- `specs/057-commission/spec.md:14-16`
- `specs/057-commission/spec.md:215-215`

## Description

Historical category reporting joins commission to OrderItem and then the current Product record, grouping by the Product's current `category_id`.

## Evidence

Commission snapshots do not store category id. Product deletion moves the row into the null group; recategorization rewrites old KPI attribution.

## Expected behavior

Reports group each commission using the category resolved and frozen when the sale was captured.

## Actual behavior

Catalog maintenance changes past finance reports without any commission or adjustment event.

## Why it matters

Trend reports, category profitability, disputes, and audit comparisons are not reproducible.

## Root cause

Category was used to resolve the rule but omitted from the persisted evidence snapshot.

## Suggested direction

Snapshot resolved category id/source on commission or immutable order evidence and report from that value. Define legacy null/backfill semantics.

## Tests required

- Product recategorization/deletion does not change prior report output.
- Legacy rows retain an explicit unknown bucket.

## Affected modules

- Product, Category, Order, and Reports.

## Dependencies / Related findings

- `BUG-006-queued-capture-uses-mutable-product-ownership-and-category.md`

## Recommendation

Make financial dimensions immutable alongside amounts.

## Acceptance criteria

- Re-running a historic category report over unchanged Commission evidence is deterministic.
- Current Product state is not joined for financial attribution.
