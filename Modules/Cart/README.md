# Cart requests

Tenant staff list recovery work through `GET /api/tenant/v1/cart-recovery`. The authenticated tenant determines which records are visible. The query accepts positive integer `page` and `per_page` values, with `perPage` as an alias. Page size defaults to 20 and is capped at 100. Invalid pagination returns HTTP 422 after access checks.

The dashboard reads `items`, `current_page`, `last_page`, `total`, `enabled` and `test_adapter_only` directly under `data`. See [recovery tests](Tests/Feature/CartRecoveryTest.php).

Buyer cart updates and deletions use `PUT` and `DELETE` on `/api/user/v1/cart/items/{itemId}`. Item IDs must contain only digits, as on the guest routes. Nonnumeric IDs return HTTP 404. See [buyer cart tests](Tests/Feature/CartControllerTest.php).

## Checkout persistence

Cart services manage transaction order, pricing and recovery decisions. The basket and item repositories scope line reads and resets by both tenant and cart. Catalog reads also check variant and product ownership, so a legacy line stays visible as unavailable without exposing another store's catalog. Guest merges use the same scoped line operations. See [tenant isolation tests](Tests/Feature/CartTenantIsolationTest.php).

## API error details

Known stock, coupon, item limit and loyalty failures keep their public messages and established statuses. Unexpected failures return the localized error message with an opaque `X-Error-Reference` for support. Do not display database or provider details. See [the cart HTTP tests](Tests/Feature/CartControllerTest.php).
