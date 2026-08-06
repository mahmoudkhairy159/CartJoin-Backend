# Data Model: Seo Module Implementation

## New Migration (additive)

### `tenant_settings` — add 6 SEO columns

| Column | Type | Notes |
|---|---|---|
| `seo_google_analytics_id` | nullable string (50) | — |
| `seo_google_tag_manager_id` | nullable string (50) | — |
| `seo_facebook_pixel_id` | nullable string (50) | — |
| `seo_robots_custom` | nullable text | Custom robots.txt content override |
| `seo_noindex_out_of_stock` | unsignedTinyInteger, default `0` | Boolean (0/1) per Constitution |
| `seo_sitemap_change_frequency` | string (20), default `weekly` | daily/weekly/monthly |

Migration location: `Modules/Tenant/Database/migrations/2026_07_11_xxxxxx_add_seo_columns_to_tenant_settings_table.php`. `down()` drops all 6 columns. The 6 column names are also appended to `TenantSetting::$fillable`.

> **Note**: `tenant_settings` belongs to the `Tenant` module, but adding
> these SEO columns there (rather than in a Seo-owned table) is the
> pattern the doc itself prescribes ("Tenant SEO Settings (stored in
> `tenant_settings`)"). The migration therefore lives in
> `Modules/Tenant/Database/migrations/` and follows Review's (071)
> precedent of one module extending another module's settings table.

## Existing Migration (rewritten in place — Constitution Principle III)

### `seo_meta_overrides` — `entity_type` column corrected

The existing `Modules/Seo/Database/migrations/2026_06_20_180100_create_seo_meta_overrides_table.php`
is rewritten **in place** (the module is scaffolded, not shipped — no data
to migrate). The only change:

| Column | Before (violates Principle III) | After (compliant) |
|---|---|---|
| `entity_type` | `$table->enum('entity_type', ['product','category','page','brand'])` | `$table->unsignedTinyInteger('entity_type')` — values `1..4` via the `SeoEntityType` enum |

The `(tenant_id, entity_type, entity_id)` unique index and
`(tenant_id, entity_type)` index are unchanged. `down()` is unchanged
(`Schema::dropIfExists`).

## Entities (existing tables, enum casts added)

### SeoRedirect (`seo_redirects` table)

| Field | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `from_path` | string | source path |
| `to_path` | string | destination path |
| `type` | unsignedSmallInteger, default `301` | **new `SeoRedirectType` enum cast** (301/302; recorded exception, see research.md R7) |
| `is_active` | unsignedTinyInteger, default `1` | Boolean (0/1) |
| `hit_count` | integer, default `0` | — |
| `created_at` / `updated_at` | timestamps | — |

Unique: `(tenant_id, from_path)`. Indexes: `INDEX(tenant_id, is_active)`.

### SeoMetaOverride (`seo_meta_overrides` table)

| Field | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `entity_type` | unsignedTinyInteger | **new `SeoEntityType` enum cast** (was native `enum`; corrected) |
| `entity_id` | bigint unsigned | — |
| `title` | string, nullable | — |
| `description` | text, nullable | — |
| `keywords` | text, nullable | — |
| `og_image` | string, nullable | persistent path; URL via `UploadFileTrait` (temp-URL limitation noted in spec Assumptions) |
| `canonical_url` | string, nullable | — |
| `noindex` | unsignedTinyInteger, default `0` | Boolean (0/1) |
| `created_at` / `updated_at` | timestamps | — |

Unique: `(tenant_id, entity_type, entity_id)`. Indexes: `INDEX(tenant_id, entity_type)`.

## Enums (new)

### `SeoRedirectType` (int-backed)

| Case | Value | HTTP meaning |
|---|---|---|
| `MOVED_PERMANENTLY` | `301` | Moved Permanently |
| `FOUND` | `302` | Found |

Full standard helper set (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()`, `values()`, `labels()`). See research.md R7 for the recorded exception to "first value is 1".

### `SeoEntityType` (int-backed)

| Case | Value | Backing model |
|---|---|---|
| `PRODUCT` | `1` | `Modules\Product\App\Models\Product` |
| `CATEGORY` | `2` | `Modules\Category\App\Models\Category` |
| `PAGE` | `3` | `Modules\Cms\App\Models\CmsPage` |
| `BRAND` | `4` | `Modules\Brand\App\Models\Brand` |

Full standard helper set. `0` is never a value (Principle III compliant).

## New Contracts (no additional schema)

- **`SeoServiceInterface`**: `createRedirect()` (chain-collapse + loop-prevention, REQ-072-001), `updateRedirect()`, `deleteRedirect()`, `listRedirects()`, `findRedirect()`, `updateMeta()`, `getMeta()` (with default fallback, REQ-072-005).
- **`SitemapGeneratorServiceInterface`**: `generateSitemap(int $tenantId): string` (returns the written index path), `getRobotsContent(int $tenantId): string`.
- **`SeoStructuredDataServiceInterface`**: `forProductJsonLd()`, `forCategoryJsonLd()`, `forBreadcrumbJsonLd()`.

## Support class

### `SeoTenantResolver` (`Modules\Seo\App\Support\SeoTenantResolver`)

Read-only guest tenant resolver for the public routes. Mirrors CMS's
`StorefrontTenantResolver` logic but Seo-local (no `Modules\Cms` import).
Resolution order: (1) any authenticated `user-api`/`tenant-api` claim;
(2) request host subdomain matched against `tenants.code`
(`LOWER(code) = LOWER(subdomain)`, 3+ host labels, rejecting `www`/empty);
(3) validated `X-Tenant-Id` header. Result validated against an existing,
active tenant (`Tenant::withoutActiveScope()` + `is_active` check). Returns
`?int` (tenant id) — the controller 404s on null.

## Middleware

### `HandleSeoRedirectsMiddleware`

Applied as a route-group middleware on the public routes in Seo's own
`web.php` (the codebase convention — no module self-registers global
middleware): checks `seo_redirects` for the current path + resolved tenant;
on match, increments `hit_count` and returns the HTTP redirect (status from
the row's `type`); otherwise passes through.

## Sitemap storage layout

```
storage/app/sitemaps/{tenant.code}/
├── sitemap.xml              # <sitemapindex> referencing the sub-sitemaps
├── sitemap-products.xml     # published, non-noindex, non-vendor-suspended products
├── sitemap-categories.xml   # active categories
├── sitemap-pages.xml        # published CmsPages
└── sitemap-brands.xml       # active brands
```

Directory key is `tenant.code` (stable, non-translated — see research.md R8).

## State / Lifecycle

`SeoRedirect` rows are stable (no status field) — `is_active` toggles
whether the middleware honors them. `SeoMetaOverride` rows are upserted
per `(tenant_id, entity_type, entity_id)` — one row per entity, updated in
place, never duplicated. Sitemap files are regenerated wholesale by
`GenerateSitemapJob` (not patched); the public route always serves whatever
the last build wrote.
