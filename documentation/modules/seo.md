# SEO Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented (072-seo, 2026-08-07) — full Contract/Service/Repository stack across Admin/Tenant/public surfaces; `SeoRedirectType`/`SeoEntityType` backed enums; redirect chain-collapse + loop-prevention; nightly `GenerateSitemapJob` (excludes `noindex` + vendor-suspended-on-this-tenant, keyed on `tenant.code`); JSON-LD structured data; host-/header-resolved public `sitemap.xml`/`robots.txt`; the 6 `tenant_settings.seo_*` columns; and a Principle-III-corrected `entity_type` column (native `enum` → `tinyInteger`). Vendor self-service meta editing is deferred pending the doc's own open "are vendor meta edits moderated?" decision; Tenant Admin manages all meta for now. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\SEO`
**Guards**: `auth:admin-api`, `auth:tenant-api`, public
**Route files**: `admin-api.php`, `tenant-api.php`
**Priority**: P1 — launch requirement; sitemap and robots.txt needed from day one

## Responsibility

Provides SEO infrastructure for every tenant storefront: XML sitemap
generation, robots.txt customization, 301/302 URL redirect management,
canonical URL enforcement, Open Graph meta tags, JSON-LD structured data
injection into API responses, and optional URL redirect hit tracking.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `SeoRedirect` | `seo_redirects` | `tenant_id`, `from_path`, `to_path`, `type` (301\|302), `is_active`, `hit_count` |
| `SeoMetaOverride` | `seo_meta_overrides` | `tenant_id`, `entity_type` (product\|category\|page\|brand), `entity_id`, `title`, `description`, `keywords`, `og_image`, `canonical_url`, `noindex` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `SeoServiceInterface` | `SeoService` |
| `SitemapGeneratorServiceInterface` | `SitemapGeneratorService` |
| `SeoStructuredDataServiceInterface` | `SeoStructuredDataService` |

### Key Service Methods
- `generateSitemap(int $tenantId): string` — builds XML, stores to disk
- `getRobotsContent(int $tenantId): string` — custom or default
- `getMeta(string $entityType, int $entityId, int $tenantId): SeoMetaResult`
- `forProductJsonLd(Product $product): array` — JSON-LD schema
- `forCategoryJsonLd(Category $category): array`
- `forBreadcrumbJsonLd(array $breadcrumbs): array`

## ACL Permission Keys (`config/acl.php`)

```
seo.redirects.manage
seo.meta.manage
seo.settings.manage
seo.sitemap.regenerate
```

## API Endpoints

```
// Tenant admin
GET|POST         /api/tenant/seo/redirects
PUT|DELETE       /api/tenant/seo/redirects/{redirect}
GET|PUT          /api/tenant/seo/settings
GET              /api/tenant/v1/seo/meta/entities/{entity_type}?search=&page=&per_page=
GET|PUT          /api/tenant/v1/seo/meta/{entity_type}/{entity_id}
POST             /api/tenant/seo/sitemap/regenerate

// Public routes (tenant-resolved from domain)
GET              /sitemap.xml
GET              /sitemap-products.xml
GET              /sitemap-categories.xml
GET              /robots.txt
```

The meta entity picker lists records in the authenticated tenant using the
`seo.meta.manage` permission. Supported types are `product`, `category`,
`page`, and `brand`. Search matches translated names or page titles. Results
contain `id` and `name` in the standard paginated envelope. Meta reads and
writes return 404 for a missing record or a record outside the tenant.

## Sitemap Generation

`GenerateSitemapJob` runs nightly via scheduler:
- Collects active products, categories, pages, brands
- Respects `noindex` overrides
- Writes gzipped sitemap index + sub-sitemaps to `storage/app/sitemaps/{tenant_slug}/`
- Public endpoint serves from storage, with 1-hour cache header

## Redirect Middleware

`HandleSeoRedirectsMiddleware` on all public API routes:
1. Query `seo_redirects` for current `request->path()` + tenant
2. If match: increment `hit_count`, return HTTP redirect
3. If no match: pass through

## JSON-LD in API Resources

Product detail resource includes:
```json
{
  "seo": {
    "title": "Red Running Shoes | Acme Store",
    "description": "...",
    "canonical_url": "https://shop.acme.com/products/red-running-shoes",
    "og_image": "https://...",
    "json_ld": { "@context": "https://schema.org/", "@type": "Product", ... }
  }
}
```

## Database Tables

### `seo_redirects`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `from_path` | varchar | — |
| `to_path` | varchar | — |
| `type` | smallint unsigned | default `301` |
| `is_active` | tinyint unsigned | default `1` |
| `hit_count` | integer | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, from_path)`. Indexes: `INDEX(tenant_id, is_active)`

---

### `seo_meta_overrides`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `entity_type` | enum(product, category, page, brand) | — |
| `entity_id` | bigint unsigned | — |
| `title` | varchar | nullable |
| `description` | text | nullable |
| `keywords` | text | nullable |
| `og_image` | varchar | nullable |
| `canonical_url` | varchar | nullable |
| `noindex` | tinyint unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, entity_type, entity_id)`. Indexes: `INDEX(tenant_id, entity_type)`

---

## Tenant SEO Settings (stored in `tenant_settings`)

```
seo_google_analytics_id
seo_google_tag_manager_id
seo_facebook_pixel_id
seo_robots_custom (text)
seo_noindex_out_of_stock (unsignedTinyInteger, default 0)
seo_sitemap_change_frequency (daily|weekly|monthly)
```

## Scheduled Jobs

| Job | Schedule | Purpose |
|---|---|---|
| `GenerateSitemapJob` | Daily 02:30 | Regenerate all tenant sitemaps |

## Dependencies

`Core`, `Tenant`, `Product`, `Category`, `Brand`, `Storefront`

---

## SEO — Business Feature Brief

### Problem & outcome

Storefronts live or die on organic discovery; per-tenant domains need per-tenant metadata, sitemaps, and structured data. Outcome: SEO metadata attachable to products/categories/CMS pages, tenant-scoped slug redirects, scheduled sitemap generation, and JSON-LD output — all resolved by the Storefront layer.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `auth:tenant-api` | Metadata CRUD, redirects, sitemap settings | Own tenant |
| Vendor Admin | `auth:vendor-api` | Product-level meta on own products (tenant may restrict) | Own vendor + current tenant |
| Guest | public | Consumes rendered meta/sitemaps | One tenant |

### User stories (MVP)

- As a **tenant admin**, I want slug changes to auto-create 301 redirects, so that link equity survives renames.
  - Acceptance: redirect chain collapse (A→B→C becomes A→C); per-tenant uniqueness of source slugs.
- As a **tenant admin**, I want a nightly sitemap job per domain, so that crawlers see fresh URLs.
  - Acceptance: only published/active entities included; vendor-suspended products drop out on next build.

### Marketplace scenarios

Multi-vendor: vendor edits to meta fields can be moderated like other material fields. Vendor on multiple tenants: meta is per tenant row.

### KPIs / risks / open decisions

KPIs: indexed-page count, redirect hit rate. Risks: redirect loops (validation), duplicate content across tenants sharing catalog text (canonical strategy). Open: are vendor meta edits moderated? hreflang support for `en/ar` in MVP?

## Tenancy Ownership (Feature 077)

SEO redirects and meta overrides are `T`; the public resolver delegates to the canonical tenant context.

### Public storefront URLs

Sitemaps point to `/product/{slug}`, `/shop?categoryId={id}`, `/shop?brandId={id}` and `/page/{slug}`. Regenerate existing tenant sitemap files after deployment. The storefront's public HTML renderer uses the tenant mapping and published API metadata for canonical links, alternate languages, social metadata and product structured data. Route sitemap XML and robots requests to Laravel.
