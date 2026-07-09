# API Contracts: Search Module — Implementation Spec

## User surface (`api/user/v1/search`) — public, guest-accessible

```
GET /api/user/v1/search/products
  Query params: q (required), categoryId?, brandId?, minPrice?, maxPrice?, inStock?, page?, per_page?
  Response: paginated ProductCollection (same shape as Modules/Product's storefront ProductResource),
            name/slug matches ranked above description-only matches
```

No authentication required (mirrors `035-product-audit`'s storefront guest-access fix). Tenant resolved via domain/subdomain context, falling back to authenticated user's `tenant_id` when present.

## Tenant surface (`api/tenant/v1/search`)

```
GET /api/tenant/v1/search/query-log
  Guard: tenant-api, tenantPermission: search-query-log.show
  Query params: zeroResultsOnly?, dateRange?, page?
  Response: paginated SearchQueryLogCollection, scoped to the authenticated tenant
```

## Admin surface (`api/admin/v1/search`)

```
GET /api/admin/v1/search/query-log
  Guard: admin-api, permission: search-query-log.show
  Query params: tenantId?, zeroResultsOnly?, dateRange?, page?
  Response: paginated SearchQueryLogCollection, any tenant (or all, if tenantId omitted)
```

## Response shape

### `ProductCollection` (via search)

Identical shape to `Modules\Product\App\resources\User\Product\ProductCollection` — Search does not introduce a new Product representation, it reuses the existing one.

### `SearchQueryLogResource`

```json
{
  "id": 1,
  "tenant_id": 1,
  "query": "wireless mouse",
  "result_count": 0,
  "filters": { "categoryId": 5, "minPrice": "10.00" },
  "created_at": "2026-07-08T..."
}
```
