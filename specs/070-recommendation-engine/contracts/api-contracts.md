# API Contract: RecommendationEngine Module Implementation

> Route naming convention: `<surface>-api.recommendations.<action>` (or
> `<surface>-api.products.<action>` for product-anchored routes). All
> controllers use `ApiResponseTrait` → `{data, success, statusCode, message}`.

## User surface (`api/user/v1`) — MODIFIED (replacing the auth-gated stub)

| Route | Auth | Description |
|---|---|---|
| `GET /products/{id}/related` | None (public) | Similar products, live-filtered + exclusions applied. Query: `?limit=` (default 8), `?placement=` |
| `GET /products/{id}/frequently-bought-together` | None (public) | Order co-occurrence rail. Query: `?limit=` (default 5) |
| `GET /recommendations/trending` | None (public) | Tenant trending rail. Query: `?limit=` (default 10) |
| `GET /recommendations/recently-viewed` | None (session) or `auth:user-api` | Guest via `X-Session-Id`; auth user by JWT. Query: `?limit=` (default 10) |
| `GET /recommendations/personalized` | `auth:user-api` required | Content-based from buyer's own tenant order history; cold-start fallback. Query: `?limit=` (default 10) |
| `POST /products/{id}/track-view` | None (public) | Queued — records a recently-viewed entry. Body: none; header `X-Session-Id` for guests |
| `POST /recommendations/{productId}/track` | None (public) | Queued — impression/click beacon. Body: `{ "rail": "related", "event": "impression"\|"click" }` |

> The current scaffold wraps the entire `user-api.php` file in
> `->middleware('auth:user-api')`. That group must be split: only the
> `personalized` action sits inside the `auth:user-api` group; the rest are
> public (research.md R2).

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard / Permission | Description |
|---|---|---|
| `GET /recommendations/exclusions` | `auth:tenant-api` + `tenantPermission:recommendations.show` | List this tenant's exclusions |
| `POST /recommendations/exclusions` | `auth:tenant-api` + `tenantPermission:recommendations.manage` | Body: `{ product_id, scope }` |
| `DELETE /recommendations/exclusions` | `auth:tenant-api` + `tenantPermission:recommendations.manage` | Body/Query: `{ product_id, scope }` |
| `POST /recommendations/pins` | `auth:tenant-api` + `tenantPermission:recommendations.manage` | Body: `{ product_id, related_product_id, placement?, sort_order? }` |
| `DELETE /recommendations/pins` | `auth:tenant-api` + `tenantPermission:recommendations.manage` | Body/Query: `{ product_id, related_product_id, placement? }` |
| `GET /recommendations/performance` | `auth:tenant-api` + `tenantPermission:recommendations.show` | Query: `?rail=`, `?days=30` |

Form Requests (`Modules/RecommendationEngine/App/Http/Requests/Tenant/...`)
validate each mutation body. `tenant_id` is **never** accepted from the body —
it is stamped from `Auth::guard('tenant-api')->user()->tenant_id` in the
controller, matching the `Banner` convention.

## Admin / Vendor surface — CONFIRMED UNCHANGED (empty)

No Admin or Vendor capability exists per the doc's own Guards header and
Actors table (Vendor Admin: "None — organic placement only, fairness rule").
Both `admin-api.php` and `vendor-api.php` remain empty.

## Response Shapes

```json
// Browse rails — success (200)
{
  "data": {
    "rail": "related",
    "products": [
      { "id": 7, "name": "...", "slug": "...", "price": "12.50", "image": "...", "score": 0.87 }
    ]
  },
  "success": true,
  "statusCode": 200,
  "message": ""
}

// Empty rail (still 200 — empty is not an error for a new/quiet tenant)
{
  "data": { "rail": "trending", "products": [] },
  "success": true,
  "statusCode": 200,
  "message": ""
}

// Personalized endpoint hit without auth (401) — standard envelope
{
  "message": "Unauthenticated.",
  "success": false,
  "statusCode": 401
}

// Curation mutation — success (200/201), via messageResponse/successResponse
{
  "data": { "id": 12, "product_id": 99, "scope": "similar", "tenant_id": 3 },
  "success": true,
  "statusCode": 201,
  "message": "Exclusion created."
}

// Track beacon — always 202 Accepted (queued, no sync work)
{
  "message": "Accepted.",
  "statusCode": 202,
  "success": true
}
```

## Cache Keys

`rec:{tenantId}:{rail}:{locale}:{paramHash}` — e.g.
`rec:3:related:en:p42:lim8`. TTL per rail from
`config/recommendations.php` (`cache.ttls.{rail}`). Invalidated by
`Cache::forget` on curation writes (pin/unpin/exclude/removeExclusion);
correctness never depends on cache freshness because serve-time
re-validation (REQ-070-001) runs on cached and uncached paths alike.
