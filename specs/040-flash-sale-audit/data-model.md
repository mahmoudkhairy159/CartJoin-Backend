# Phase 1 Data Model: FlashSale Module — Compliance Audit

## Schema Change

None. `sold_count`/`stock_limit` already exist on `flash_sale_products`.

## Existing Entities (unchanged)

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| FlashSale | `flash_sales` | `tenant_id`, `starts_at`, `ends_at`, `status` (FlashSaleStatus) | Yes |
| FlashSaleProduct | `flash_sale_products` | `flash_sale_id`, `product_variant_id`, `sale_price`, `stock_limit`, `sold_count` | Yes (via `flash_sale_id`); must also match tenant on `product_variant_id` |

## New Code-Level Components (not schema)

| Class/Method | Purpose |
|---|---|
| `FlashSaleProductService::incrementSoldCount(int $flashSaleProductId, int $quantity)` | Atomic conditional-`UPDATE` enforcing `stock_limit`; returns bool success |
| `Modules/FlashSale/App/Listeners/IncrementFlashSaleSoldCount.php` | Listens for `OrderConfirmed`, resolves affected `FlashSaleProduct` rows from the order's line items, calls the atomic increment; falls back silently (no exception) if the cap is already hit |

## Code-Level Changes to Existing Classes

| Class | Before | After |
|---|---|---|
| `FlashSaleService::activate()/end()/cancel()` | Read-then-write, no lock | Wrapped in `DB::transaction()` with `lockForUpdate()` |
| `ActivateScheduledFlashSales`/`EndExpiredFlashSales` jobs | Same unprotected pattern | Same transaction/lock wrapping |
| `Tenant/FlashSaleProduct/{Store,Update}FlashSaleProductRequest.php` | `exists:product_variants,id` (global) | Adds a tenant-catalog-membership check |
| `FlashSaleStatus` enum | `values()`/`labels()` only | Adds `getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()` |
| `documentation/modules/flash-sale.md` | Status: "Scaffolded" | Status: "Implemented" |

## State Transitions

No new states. The fix adds locking around the existing `pending → active → ended/cancelled` transitions; no new status values are introduced.
