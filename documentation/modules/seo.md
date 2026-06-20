# SEO Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\SEO`
**Guards**: `auth:admin`, `auth:tenant-admin`, public
**Route files**: `admin-api.php`, `tenant-api.php`, `public-api.php`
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
GET|PUT          /api/tenant/seo/meta/{entity_type}/{entity_id}
POST             /api/tenant/seo/sitemap/regenerate

// Public routes (tenant-resolved from domain)
GET              /sitemap.xml
GET              /sitemap-products.xml
GET              /sitemap-categories.xml
GET              /robots.txt
```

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
