# Quickstart: Verifying the Search Module Implementation

## Scenario 1: Guest product search

1. As an unauthenticated guest, `GET /api/user/v1/search/products?q=mouse` against a known tenant's domain — expect published Tenant A products matching "mouse", no 401.
2. Confirm a product whose translated name contains "mouse" ranks above one that only mentions "mouse" in its description.

## Scenario 2: Filter combination

1. Search with `q=mouse&categoryId=X&minPrice=10&maxPrice=50&inStock=1` — expect only results satisfying all filters simultaneously.

## Scenario 3: Query logging

1. Perform a search — confirm the response returns immediately (no added latency).
2. Shortly after, confirm a `search_query_logs` row exists for that tenant/query with the correct `result_count`.
3. Search for something with no matches — confirm the logged row has `result_count = 0`.

## Scenario 4: Tenant/Admin visibility

1. As a Tenant Admin, `GET /api/tenant/v1/search/query-log` — expect only your own tenant's logged queries.
2. As a Platform Admin, `GET /api/admin/v1/search/query-log?tenant_id=X` — expect Tenant X's queries; omit `tenant_id` — expect all tenants'.
3. As a Tenant Admin, attempt to access another tenant's query log — expect 404.

## Scenario 5: No regression to Product

1. Confirm `Modules/Product`'s own list/filter endpoints behave identically to before this module existed — Search calls `ProductServiceInterface`, it does not modify Product's code.
2. Run `Modules/Search/tests/Feature` (`php artisan test Modules/Search`) — all cases pass.
