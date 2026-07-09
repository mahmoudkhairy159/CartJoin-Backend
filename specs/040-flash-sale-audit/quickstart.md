# Quickstart: Verifying the FlashSale Module Audit

## Scenario 1: Stock cap enforcement

1. Create a flash sale product with `stock_limit = 1`, `sold_count = 0`.
2. Confirm two orders concurrently for that variant at the sale price — expect exactly one to succeed at the sale price and the other to fall back to regular price (never both, never neither in a way that exceeds the cap).

## Scenario 2: Checkout-time re-verification

1. Add a flash-sale-priced item to cart, then let the flash sale expire (or exhaust its stock via another order) before confirming.
2. Confirm the order — expect the line item to bill at the regular price, not the stale flash-sale price.

## Scenario 3: Race-safe status transitions

1. Trigger `activateScheduled` and a manual admin `activate()` call concurrently on the same flash sale.
2. Confirm the flash sale ends in a single consistent status with no duplicate lifecycle events fired.

## Scenario 4: Tenant-scoped variant enrollment

1. As a Tenant Admin, attempt to enroll a `product_variant_id` belonging to a different tenant's catalog — expect a 422 validation error.

## Scenario 5: No regression

1. Run `Modules/FlashSale/tests/Feature` (`php artisan test Modules/FlashSale`) — all cases pass.
2. Manually exercise CRUD, scheduling display, and `Pricing\FlashSaleStage` price resolution — confirm identical behavior to pre-audit.
