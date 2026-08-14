# [BUG] Cross-tenant adjustment links corrupt reversal headroom

**Module:** Commission
**Category:** bug
**Severity:** critical
**Priority:** P0
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Actions/CreateCommissionAdjustmentAction.php:85-102`
- `Modules/Commission/App/Repositories/CommissionAdjustmentRepository.php:23-31`

**Related code:**
- `Modules/Commission/App/Http/Requests/Tenant/CommissionAdjustment/StoreCommissionAdjustmentRequest.php:20-30`
- `Modules/Commission/Database/migrations/2026_08_05_260200_extend_commission_adjustments_table.php:20-40`

**Related specs:**
- `specs/057-commission/spec.md:198-201`
- `specs/057-commission/spec.md:217-217`

## Description

A tenant may submit any `order_item_commission_id`. The action looks it up globally and validates only currency; it never requires the commission to share the tenant, vendor, order, or item. Missing ids are also accepted, and the column has no foreign key.

## Evidence

The tenant request exposes the linkage id. `OrderItemCommission::find()` is unscoped, while `sumReversedFor()` later sums every adjustment carrying that id without a tenant predicate.

## Expected behavior

Every optional financial linkage is resolved within the adjustment's tenant/vendor scope and must match all supplied order identifiers; wrong-scope ids return 404.

## Actual behavior

An approved tenant can create its own adjustment linked to another tenant's same-currency commission, and that row changes the foreign commission's reversal headroom.

## Why it matters

This crosses the platform's absolute tenant boundary and can alter another business's commission liability and refund accounting.

## Root cause

The write path treats reference ids as descriptive metadata instead of tenant-scoped financial relationships, while the downstream cap query trusts them globally.

## Reproduction / Failure scenario

1. Learn or guess another tenant's commission id using the same currency.
2. Create a positive or negative manual adjustment with that id.
3. Refund the foreign order line.
4. Its cap calculation includes the attacking tenant's adjustment.

## Suggested direction

Resolve and lock the linked commission with tenant/vendor predicates, validate order/item/currency consistency, reject absent links, and include tenant scope in every linked-adjustment aggregate. Add enforceable relational constraints where compatible with retained history.

## Tests required

- Tenant and platform adjustment tests for every mismatched relationship field.
- Wrong-tenant ids return 404 without existence leakage.
- Reversal sums cannot include any foreign-tenant row.

## Affected modules

- Refund, SettlementPayout, Tenant, and Vendor.

## Dependencies / Related findings

- `BUG-004-manual-adjustments-distort-refund-clawback-caps.md`

## Recommendation

Block manual adjustments until linkage validation and tenant-scoped aggregation are fixed.

## Acceptance criteria

- No adjustment can reference a commission outside its exact tenant/vendor/order/item/currency scope.
- Reversal headroom queries are tenant-scoped independently of write validation.
- Cross-tenant regression tests prove identical 404 behavior.

## Review status update

Fixed on 2026-08-14. `CreateCommissionAdjustmentAction` now resolves linked commissions inside the supplied tenant/vendor/currency scope, rejects missing or mismatched links, and derives order identifiers from the validated commission. Reversal headroom aggregation is independently tenant-scoped.
