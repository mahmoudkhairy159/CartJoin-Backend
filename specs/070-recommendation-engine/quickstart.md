# Quickstart: Verifying the RecommendationEngine Implementation

> The tenant is resolved from context (domain/`X-Tenant-ID`); it never appears
> in the request body. Guest endpoints use an optional `X-Session-Id` header.

## Scenario 1 — REQ-070-001/002/009: Public related products with serve-time re-validation

```bash
# No Authorization header needed — related is public.
curl -s "/api/user/v1/products/42/related"
# Expect 200: { data: { rail: "related", products: [ { id, name, slug, price, image, score } ] }, success: true }

# Mark the top result out of stock (via the Inventory-backed StockResolver),
# then re-request. The product must disappear even though its precomputed row still exists.
curl -s "/api/user/v1/products/42/related"
# Expect: the sold-out product no longer appears.
```

## Scenario 2 — REQ-070-004: Recently viewed (guest session)

```bash
# Guest records a view (queued → Redis).
curl -s -X POST "/api/user/v1/products/42/track-view" -H "X-Session-Id: abc"
# Expect: { message: "Accepted.", statusCode: 202, success: true }

# Read it back as the same guest (no auth).
curl -s "/api/user/v1/recommendations/recently-viewed" -H "X-Session-Id: abc"
# Expect: product 42 in the list.

# View it again — must NOT duplicate.
curl -s -X POST "/api/user/v1/products/42/track-view" -H "X-Session-Id: abc"
curl -s "/api/user/v1/recommendations/recently-viewed" -H "X-Session-Id: abc"
# Expect: product 42 appears exactly once.

# A different session id gets a different (empty) list — no cross-session leakage.
curl -s "/api/user/v1/recommendations/recently-viewed" -H "X-Session-Id: other"
# Expect: empty products array.
```

## Scenario 3 — REQ-070-005: Tenant curation overrides scoring

```bash
# Exclude product 99 from the "similar" scope (tenant admin JWT).
curl -s -X POST "/api/tenant/v1/recommendations/exclusions" \
  -H "Authorization: Bearer <tenant-admin-jwt>" \
  -H "Content-Type: application/json" \
  -d '{"product_id": 99, "scope": "similar"}'
# Expect 201: { data: { id, product_id: 99, scope: "similar", tenant_id }, success: true }

curl -s "/api/user/v1/products/42/related"
# Expect: product 99 never appears in the related rail.

# Pin product 77 ahead of computed candidates.
curl -s -X POST "/api/tenant/v1/recommendations/pins" \
  -H "Authorization: Bearer <tenant-admin-jwt>" \
  -H "Content-Type: application/json" \
  -d '{"product_id": 42, "related_product_id": 77, "placement": "product_page", "sort_order": 0}'
curl -s "/api/user/v1/products/42/related"
# Expect: product 77 appears first, ahead of higher-scored computed candidates.

# Exclude from "trending" only — then trending still excludes it, related does not.
curl -s -X POST "/api/tenant/v1/recommendations/exclusions" \
  -H "Authorization: Bearer <tenant-admin-jwt>" \
  -H "Content-Type: application/json" \
  -d '{"product_id": 99, "scope": "trending"}'
```

## Scenario 4 — REQ-070-003: Frequently bought together (real co-occurrence)

```bash
# Requires fixture orders with paid/confirmed status sharing products.
curl -s "/api/user/v1/products/42/frequently-bought-together"
# Expect 200: products that co-occur with 42 in paid confirmed orders,
#             live-filtered (out-of-stock co-occurring items removed).
```

## Scenario 5 — REQ-070-006: Trending (sales velocity)

```bash
curl -s "/api/user/v1/recommendations/trending?limit=10"
# Expect 200: products ordered by recent sales velocity, live-filtered.
```

## Scenario 6 — REQ-070-007: Cold-start bestseller fallback

```bash
# A brand-new buyer with no order history requests personalized picks.
curl -s "/api/user/v1/recommendations/personalized" -H "Authorization: Bearer <user-jwt>"
# Expect 200: bestsellers in the user's recently-viewed categories,
#             else tenant trending — never an error or empty-when-stock-exists.
```

## Scenario 7 — REQ-070-008: Personalized (own history, no cross-tenant leakage)

```bash
# A user who has ordered only in tenant A (in categories X, Y).
curl -s "/api/user/v1/recommendations/personalized" -H "Authorization: Bearer <user-jwt>"
# Expect 200: products predominantly in categories X/Y, all in tenant A,
#             none from any other tenant, excluding already-purchased products.
```

## Scenario 8 — REQ-070-009/010: Public access + non-blocking telemetry

```bash
# Public browse rails succeed unauthenticated.
curl -s -o /dev/null -w "%{http_code}\n" "/api/user/v1/products/42/related"                 # 200
curl -s -o /dev/null -w "%{http_code}\n" "/api/user/v1/recommendations/trending"           # 200

# Personalized requires auth.
curl -s -o /dev/null -w "%{http_code}\n" "/api/user/v1/recommendations/personalized"       # 401

# Impression beacon returns 202 immediately (queued, no sync write).
curl -s -X POST "/api/user/v1/recommendations/42/track" \
  -H "Content-Type: application/json" \
  -d '{"rail": "related", "event": "impression"}'
# Expect: { message: "Accepted.", statusCode: 202, success: true }
# recommendation_metrics is populated only after the queue worker runs.
```

## REQ-070-011 — Tenant performance view

```bash
curl -s "/api/tenant/v1/recommendations/performance?rail=trending&days=30" \
  -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect 200: aggregated impressions/clicks per rail/day for THIS tenant only.
```

## Regression check

```bash
php artisan test Modules/RecommendationEngine/tests
```
