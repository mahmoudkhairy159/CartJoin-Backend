# Data Model: Seo Module Implementation

## New Migration

### `tenant_settings` — add 6 SEO columns

| Column | Type | Notes |
|---|---|---|
| `seo_google_analytics_id` | nullable string | — |
| `seo_google_tag_manager_id` | nullable string | — |
| `seo_facebook_pixel_id` | nullable string | — |
| `seo_robots_custom` | nullable text | Custom robots.txt content override |
| `seo_noindex_out_of_stock` | boolean, default `false` | — |
| `seo_sitemap_change_frequency` | string, default `weekly` | daily/weekly/monthly |

`down()` drops all 6 columns.

## Entities (existing schema, enum casts added)

### SeoRedirect (`seo_redirects` table)

| Field | Type | Notes |
|---|---|---|
| `type` | smallint → **new `SeoRedirectType` backed enum cast** | 301/302 |

### SeoMetaOverride (`seo_meta_overrides` table)

| Field | Type | Notes |
|---|---|---|
| `entity_type` | enum → **new `SeoEntityType` backed enum cast** | product/category/page/brand |

## New Contracts (no additional schema)

- **`SeoServiceInterface`**: `createRedirect()` (chain-collapse + loop-prevention, REQ-072-001), `updateMeta()`, `getMeta()` (with default fallback, REQ-072-005).
- **`SitemapGeneratorServiceInterface`**: `generateSitemap(int $tenantId): string`, `getRobotsContent(int $tenantId): string`.
- **`SeoStructuredDataServiceInterface`**: `forProductJsonLd()`, `forCategoryJsonLd()`, `forBreadcrumbJsonLd()`.

## Middleware

### `HandleSeoRedirectsMiddleware`

Applied to public routes: checks `seo_redirects` for the current path +
resolved tenant; on match, increments `hit_count` and returns the redirect;
otherwise passes through.

## State / Lifecycle

`SeoRedirect` rows are stable (no status field) — `is_active` toggles
whether the middleware honors them. `SeoMetaOverride` rows are upserted
per `(tenant_id, entity_type, entity_id)` — one row per entity, updated in
place, never duplicated.
