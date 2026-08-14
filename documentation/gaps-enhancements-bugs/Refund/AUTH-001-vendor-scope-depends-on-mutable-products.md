# [AUTH] Vendor scope depends on mutable products

**Module:** Refund
**Category:** auth
**Severity:** high
**Priority:** P1
**Status:** fixed (2026-08-14)
**Confidence:** high

**Location(s):**
- `Modules/Refund/App/Repositories/RefundRepository.php:69-131`

**Related code:**
- `Modules/Order/App/Models/OrderItem.php:27-41`
- `Modules/Order/App/Models/OrderItem.php:71-84`
- `Modules/Product/App/Models/Product.php:29-75`
- `Modules/Product/App/Http/Controllers/Tenant/ProductController.php:144-163`

**Related documentation:**
- `documentation/modules/refund.md:61-74`
- `documentation/business-requirements/vendor-admin.md:116-126`

**Related specs:**
- `specs/052-refund/spec.md:135-143`

## Description

Historical Refund vendor ownership is calculated through the current Product row. OrderItem/RefundItem persist no immutable vendor snapshot, and products can be hard-deleted.

## Evidence

Both vendor ownership and eager-loaded item scope inner-join `order_items.product_id → products.vendor_id`. Product does not use SoftDeletes, and tenant/vendor controllers expose destroy actions. Once a Product row disappears, the original vendor's historical refund line drops out of the query. Reassignment would transfer visibility to the new current vendor.

## Expected behavior

Refund visibility and financial ownership should follow the immutable vendor that sold the order item, regardless of later catalog lifecycle.

## Actual behavior

Mutable/deleted catalog data controls who can see a historical financial record.

## Why it matters

The rightful vendor can lose evidence needed for disputes and settlements; a different vendor can gain aggregate/refund visibility. Historical finance cannot depend on current catalog joins.

## Root cause

Order items snapshot names/prices but not vendor identity, so downstream modules reuse a mutable relationship as authorization state.

## Reproduction / Failure scenario

1. Complete an order and create a refund for vendor A's product.
2. Confirm vendor A can view it.
3. Hard-delete the Product.
4. The Refund disappears from vendor A's scoped queries even though the sale/refund is unchanged.

## Suggested direction

Persist immutable vendor_id (and tenant-vendor relationship identity where needed) on OrderItem/refund allocation at checkout, then authorize/report from that snapshot. Preserve financial source rows under deletion-retention rules.

## Tests required

- Product deletion does not alter historical vendor Refund visibility.
- Any permitted catalog ownership change does not transfer historical records.
- Shared refunds still return only the authenticated vendor's snapshotted lines.

## Affected modules

- Order, Product, Commission, SettlementPayout, OrderReturn, and Reports.

## Dependencies / Related findings

- `DATA-001-refunds-do-not-identify-their-source-decision.md`

## Recommendation

Remove mutable Product state from financial authorization queries.

## Acceptance criteria

- Vendor ownership is frozen with the order/refund financial snapshot.
- Catalog deletion/reassignment cannot change refund visibility.
- Existing historical rows have a safe backfill/quarantine strategy.

## Resolution (2026-08-14)

Added a nullable, indexed `order_items.vendor_id` snapshot, written by
`CheckoutService` at order placement from the purchased product's vendor.
`RefundRepository::whereOwnedByVendor()`/`loadVendorItems()` now match on
`order_items.vendor_id` first, falling back to the legacy
`products.vendor_id` join only when the snapshot is `NULL`. A migration
best-effort backfills existing rows from the current product join
(portable, chunked — no cross-database `UPDATE…JOIN`). See
[Modules/Order/App/Services/CheckoutService.php](../../../Modules/Order/App/Services/CheckoutService.php),
[Modules/Refund/Database/migrations/2026_08_14_221200_add_vendor_id_to_order_items.php](../../../Modules/Refund/Database/migrations/2026_08_14_221200_add_vendor_id_to_order_items.php),
[Modules/Refund/App/Repositories/RefundRepository.php](../../../Modules/Refund/App/Repositories/RefundRepository.php),
and
[VendorRefundScopingTest::test_product_deletion_does_not_hide_the_vendors_historical_refund](../../../Modules/Refund/Tests/Feature/VendorRefundScopingTest.php).
