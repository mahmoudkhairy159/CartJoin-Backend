# API Contract: Seo Module — Implementation

## Tenant surface (`api/tenant/v1`) — NEW

All routes under `Route::prefix('v1')->name('tenant-api.')->middleware('auth:tenant-api')`,
with per-action `tenantPermission:<key>` applied in the controller
constructor (matching Review's convention).

| Method | Route | Route name | Permission | Description |
|---|---|---|---|---|
| `GET` | `/seo/redirects` | `tenant-api.seo.redirects.index` | `seo.redirects.manage` | List (filtered, paginated) |
| `POST` | `/seo/redirects` | `tenant-api.seo.redirects.store` | `seo.redirects.manage` | Create — chain-collapsed on write |
| `PUT` | `/seo/redirects/{redirect}` | `tenant-api.seo.redirects.update` | `seo.redirects.manage` | Update — 404 if cross-tenant |
| `DELETE` | `/seo/redirects/{redirect}` | `tenant-api.seo.redirects.destroy` | `seo.redirects.manage` | Delete — 404 if cross-tenant |
| `GET` | `/seo/meta/{entityType}/{entityId}` | `tenant-api.seo.meta.show` | `seo.meta.manage` | Show one override-or-default block |
| `PUT` | `/seo/meta/{entityType}/{entityId}` | `tenant-api.seo.meta.update` | `seo.meta.manage` | Upsert override |
| `GET` | `/seo/settings` | `tenant-api.seo.settings.show` | `seo.settings.manage` | Read the 6 `tenant_settings` SEO fields |
| `PUT` | `/seo/settings` | `tenant-api.seo.settings.update` | `seo.settings.manage` | Update them |
| `POST` | `/seo/sitemap/regenerate` | `tenant-api.seo.sitemap.regenerate` | `seo.sitemap.regenerate` | Manual trigger (dispatches `GenerateSitemapJob`; same logic as nightly) |

`{entityType}` route-model-bound as a `SeoEntityType` enum value (`product`/`category`/`page`/`brand`). `{entityId}` is the backing entity's id.

## Admin surface (`api/admin/v1`) — NEW

All routes under `Route::prefix('v1')->name('admin-api.')->middleware('auth:admin-api')`,
with per-action `permission:<key>` in the controller constructor.

| Method | Route | Route name | Permission | Description |
|---|---|---|---|---|
| `GET` | `/seo/redirects` | `admin-api.seo.redirects.index` | `seo.redirects.show` | Cross-tenant oversight (filterable by `tenant_id`) |
| `GET` | `/seo/meta` | `admin-api.seo.meta.index` | `seo.meta.show` | Cross-tenant meta-override oversight |

The Admin surface is read-only oversight (no create/update/delete) —
mutations are the tenant's responsibility; this matches the doc's "Platform
Admin: cross-tenant oversight" actor description.

## Public routes (`web.php`, host-/header-resolved, no auth) — NEW

Resolved via `SeoTenantResolver` (host subdomain → `tenants.code`, or
`X-Tenant-Id` header). 1-hour `Cache-Control` header. Redirect middleware
applied as a route-group middleware.

| Method | Route | Description |
|---|---|---|
| `GET` | `/sitemap.xml` | Sitemap index |
| `GET` | `/sitemap-{type}.xml` | Sub-sitemap (`type` ∈ `products`, `categories`, `pages`, `brands`) |
| `GET` | `/robots.txt` | Custom (`tenant_settings.seo_robots_custom`) or default content |

404 when the tenant cannot be resolved (never an arbitrary/global response).

## User/Vendor surface — REMOVED / CONFIRMED UNCHANGED

No User-facing capability exists per the doc's own Route-files declaration
— the stray stub is removed (User controller + `user-api.php` emptied).
Vendor Admin is deferred per Clarifications — `vendor-api.php` stays empty.

## Response shapes

### Redirect resource (`SeoRedirectResource`)

```json
{
  "data": {
    "id": 12,
    "from_path": "/old-shoes",
    "to_path": "/running-shoes",
    "type": 301,
    "type_label": "Moved Permanently",
    "is_active": true,
    "hit_count": 142,
    "tenant_id": 7,
    "created_at": "...",
    "updated_at": "..."
  },
  "success": true,
  "statusCode": 200,
  "message": "..."
}
```

### Meta resource (`SeoMetaResource`) — override-or-default

Always complete (REQ-072-005); when no override exists, fields are derived
from the entity itself:

```json
{
  "data": {
    "entity_type": "product",
    "entity_id": 42,
    "title": "Red Running Shoes | Acme Store",
    "description": "...",
    "keywords": null,
    "canonical_url": "https://shop.acme.com/products/red-running-shoes",
    "og_image": "https://...",
    "noindex": false,
    "json_ld": {
      "@context": "https://schema.org/",
      "@type": "Product",
      "name": "Red Running Shoes",
      "image": ["https://..."],
      "description": "...",
      "sku": "RRS-001",
      "offers": {
        "@type": "Offer",
        "price": "199.99",
        "priceCurrency": "USD",
        "availability": "https://schema.org/InStock"
      }
    }
  },
  "success": true,
  "statusCode": 200,
  "message": "..."
}
```

`offers.price` is the product's minimum active variant price
(`product_variants` where `is_active = 1` and `price > 0`), as a decimal:2
string (bcmath-safe). `json_ld` is omitted for entity types without a
structured-data builder.

### Settings resource (`SeoSettingsResource`)

Exposes only the 6 `tenant_settings` SEO fields
(`seo_google_analytics_id`, `seo_google_tag_manager_id`,
`seo_facebook_pixel_id`, `seo_robots_custom`,
`seo_noindex_out_of_stock`, `seo_sitemap_change_frequency`) — never the
whole `TenantSetting` row (which holds unrelated tenant config).

### Error envelope (unchanged project convention)

Validation errors via `BaseFormRequest::failedValidation()`:
`{errors, message, statusCode: 422}`, HTTP 422. Cross-tenant access → HTTP
404 (never 403). Loop/loop-would-result redirects → HTTP 422 with a
specific reason message.
