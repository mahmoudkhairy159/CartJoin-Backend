# API Contract: Storefront Module — Implementation

All routes are prefixed per surface: `api/admin/v1`, `api/tenant/v1`,
`api/user/v1`. Route names are `<surface>-api.storefront.<entity>.<action>`.

## Public / User surface (`api/user/v1`) — REWRITTEN (replaces the stub)

Guest-accessible (no `auth:user-api`), tenant resolved from context
(auth claim → host subdomain → validated `X-Tenant-ID` header) via a
`StorefrontTenantResolver` matching CMS's. Unresolvable/invalid tenant
→ **404** (anti-enumeration).

| Method | Route | Auth | Description |
|---|---|---|---|
| `GET` | `/storefront/home` | none | Composed home page (banners + `home_config` sections + content blocks) |
| `GET` | `/storefront/products` | none | Composed, filterable product listing (`search`, `categoryId`, `brandId`, `minPrice`, `maxPrice`, `sort`, `page`, `per_page` ≤ 12) |
| `GET` | `/storefront/products/{slug}` | none | Composed product detail (variants, stock badge, rating summary, related, SEO) |
| `GET` | `/storefront/settings` | none | Public-safe settings subset (announcement bar, branding, social, copyright — **no** `maintenance_mode` internals, **no** `tenant_id`) |

`GET /storefront/products/{slug}` and `GET /storefront/products` for an
unpublished / suspended-vendor / unresolvable-tenant case return **404**.

## Tenant surface (`api/tenant/v1`) — NEW

`auth:tenant-api` + `tenantPermission:storefront.settings.manage`. The
controller resolves `tenant_id` **lazily per action** from the JWT
(`Auth::guard('tenant-api')->user()->tenant_id`), never in the
constructor (citing the `030` constructor-caching bug).

| Method | Route | Permission | Description |
|---|---|---|---|
| `GET` | `/storefront/settings` | `storefront.settings.manage` | Full settings (incl. `maintenance_mode`, `home_config`) |
| `PUT` | `/storefront/settings` | `storefront.settings.manage` | Update settings (body never carries `tenant_id`) |
| `GET` | `/storefront/home-config` | `storefront.settings.manage` | The `home_config` layout doc |
| `PUT` | `/storefront/home-config` | `storefront.settings.manage` | Update only `home_config` |

## Admin surface (`api/admin/v1`) — NEW

`auth:admin-api` + `permission:storefront.settings.manage`. Read-only
oversight; the admin body may supply `tenant_id` as a query param
(`?tenant_id=N`) for cross-tenant visibility (sanctioned Principle-I
exception, as in Banner/Admin).

| Method | Route | Permission | Description |
|---|---|---|---|
| `GET` | `/storefront/settings` | `storefront.settings.show` | Any tenant's settings (via `?tenant_id=`) |

## Vendor surface — CONFIRMED UNCHANGED (empty)

No Vendor-facing Storefront capability exists in this MVP per both doc
sections ("vendor pages Phase 2"). `vendor-api.php` stays empty.

## Response shapes

### `GET /storefront/home` (composed)
```json
{
  "data": {
    "banners": {
      "homepage_hero": [ /* active banners */ ],
      "homepage_promo": [ /* ... */ ]
    },
    "sections": [
      {"type": "featured_category", "category": { "id": 12, "name": "..." }, "products": [ /* up to `limit` */ ]},
      {"type": "featured_products", "label": "Trending", "products": [ /* ... */ ]}
    ],
    "content_blocks": [ /* active CMS blocks */ ],
    "settings": { "announcement_bar": { /* ... */ }, "branding": { /* ... */ } }
  },
  "success": true,
  "statusCode": 200,
  "message": null
}
```

### `GET /storefront/products/{slug}` (composed)
```json
{
  "data": {
    "product": { "id": 1, "name": "...", "variants": [...], "stock_status": "in_stock|out_of_stock|unknown", "images": [...] },
    "rating_summary": { "avg_rating": 4.5, "review_count": 12, "histogram": { "1": 0, "2": 1, "3": 0, "4": 4, "5": 7 } },
    "related_products": [ /* eligibility-filtered */ ],
    "seo": { "title": "...", "description": "...", "canonical_url": "...", "og_image": "...", "json_ld": { "@type": "Product", "..." } },
    "banners": { "product_page_side": [ /* ... */ ] }
  },
  ...
}
```

### `GET /storefront/products` (composed listing)
```json
{
  "data": { "data": [ /* paginated products */ ], "pagination": { /* ... */ } },
  "success": true, "statusCode": 200, "message": null
}
```

`tenant_id` never appears in **any** response, on **any** surface.
Maintenance-mode 503 body:
```json
{ "data": [], "success": false, "statusCode": 503, "message": "<maintenance_message or default>" }
```
