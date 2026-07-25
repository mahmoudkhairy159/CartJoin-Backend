# API Contract: Seo Module — Implementation

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET\|POST /seo/redirects` | `tenantPermission:seo.redirects.manage` | Chain-collapsed on create |
| `PUT\|DELETE /seo/redirects/{redirect}` | `tenantPermission:seo.redirects.manage` | 404 if cross-tenant |
| `GET\|PUT /seo/settings` | `tenantPermission:seo.settings.manage` | The 6 new `tenant_settings` SEO fields |
| `GET\|PUT /seo/meta/{entityType}/{entityId}` | `tenantPermission:seo.meta.manage` | — |
| `POST /seo/sitemap/regenerate` | `tenantPermission:seo.sitemap.regenerate` | Manual trigger, same logic as the nightly job |

## Public routes (`web.php`, domain-resolved) — NEW

| Route | Description |
|---|---|
| `GET /sitemap.xml` | Sitemap index |
| `GET /sitemap-{type}.xml` | Sub-sitemap (products/categories/pages/brands) |
| `GET /robots.txt` | Custom or default content |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /seo/redirects` | `permission:seo.redirects.manage` | Cross-tenant oversight |

## User/Vendor surface — REMOVED / CONFIRMED UNCHANGED

No User-facing capability exists per the doc's own Route-files declaration
— the stray stub is removed. Vendor Admin is deferred per Clarifications —
`vendor-api.php` stays empty.

## Response shape

`SeoMetaResource` exposes `title`/`description`/`canonical_url`/
`og_image`/`json_ld` (nested), matching the doc's own documented Product
detail resource shape.
