# Search Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented (Phase-1 MVP) — DB-level search reusing Product's filter machinery; Scout/Meilisearch deferred. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Search`
**Guards**: public (guest), `auth:user-api`, `auth:tenant-api`, `auth:admin-api`
**Route files**: `user-api.php`, `tenant-api.php`, `admin-api.php`
**Priority**: P1 - product discovery
**Implemented**: 2026-07-31 (commit `d8c6ffa`)

## Responsibility

Phase-1 MVP: tenant-scoped, guest-accessible DB-level product search via
Product's existing `ProductFilter` machinery. Asynchronous query logging for
analytics. Tenant admin and platform admin query-log visibility.

Scout/Meilisearch, autocomplete, synonyms, and typo tolerance are explicitly
deferred to a future phase driven by a data-backed engine-selection decision.

## Key Entities

| Model | Table | Purpose |
|---|---|---|
| `SearchQueryLog` | `search_query_logs` | `tenant_id`, `query`, `result_count`, `filters_json`, `created_at` — async-logged via `LogSearchQueryJob` |

No `SearchSynonym` model in Phase-1 (synonyms deferred).

## Architecture

```
User\SearchController → SearchServiceInterface → SearchService → ProductServiceInterface → ProductFilter
                                                    └→ SearchQueryLogRepository → SearchQueryLog
                                                    └→ LogSearchQueryJob (async, default queue)
Tenant\SearchController → SearchServiceInterface → getTenantQueryLog()
Admin\SearchController  → SearchServiceInterface → getQueryLog()
```

- `SearchService` injects `ProductServiceInterface` (contract, not direct model) to reuse Product's full filter pipeline.
- Additive `searchContent()` and `relevance()` methods on `ProductFilter` extend the existing `search()` filter to also match translated description and apply CASE-based relevance ordering.
- `relevance()` pins `products.*` onto the select list before appending its raw
  `CASE` column. Calling `selectRaw()` on an untouched builder replaces the
  whole select list, which would hydrate products carrying only the computed
  score — no `id`, no `sku`, no price.
- `relevance()` is deliberately locale-agnostic, matching `searchContent()`,
  which searches translations in every locale.
- `getTenantQueryLog()` applies the resolved `tenant_id` last, so no caller can
  widen the scope past its own tenant; `getQueryLog()` is the unscoped admin
  entry point.
- `SearchQueryLogRepository` is a concrete repository (no interface, per project convention).

## API Endpoints

```
GET  /api/user/v1/search/products       ?q={query}&categoryId=&brandId=&minPrice=&maxPrice=&inStock=&per_page=
     Public (no auth) — tenant resolved via X-Tenant-ID header or authenticated user's tenant_id
     Returns ProductCollection (data + pagination)

GET  /api/tenant/v1/search/query-log    ?zeroResultsOnly=&dateRange[from]=&dateRange[to]=&page=
     auth:tenant-api + tenantPermission:search-query-log.show
     Scoped to authenticated tenant admin's tenant_id
     Returns SearchQueryLogCollection

GET  /api/admin/v1/search/query-log     ?tenantId=&zeroResultsOnly=&dateRange[from]=&dateRange[to]=&page=
     auth:admin-api + permission:search-query-log.show
     Cross-tenant (optional tenantId filter)
     Returns SearchQueryLogCollection
```

## Tenant Resolution (Storefront)

1. If any scoped guard is authenticated (`user-api` / `tenant-api` / `vendor-api`), use that user's `tenant_id`.
2. Otherwise, read `X-Tenant-ID` from the request header, validate (numeric, positive, tenant exists, `is_active=1`).
3. Unresolvable → **404** (anti-enumeration, per Constitution Principle I).

`tenant_id` never comes from the request body.

## Search Filters (passed to ProductService::getAll)

| Filter key | Source | Purpose |
|---|---|---|
| `tenantId` | Resolved tenant | Scope to tenant |
| `published` | `true` (hardcoded) | Only published, active products with active priced variants |
| `searchContent` | `q` parameter | Matches SKU, slug, name, description (translated), tenant name/code |
| `relevance` | `q` parameter | CASE-based ordering: name/slug (score 3-4) > description (score 1) |
| `categoryId` | Optional query param | Filter by category |
| `brandId` | Optional query param | Filter by brand |
| `minPrice` / `maxPrice` | Optional query params | Price range filter |
| `inStock` | Optional query param (forwarded only when truthy) | Active variants only |

`ProductFilter::inStock()` ignores its argument and always narrows to products
with an active variant — which the forced `published` filter already requires.
Until `Inventory` lands, `inStock` is therefore a no-op on this endpoint; it is
forwarded only when truthy so that `inStock=0` cannot silently narrow results.
"In stock" currently means "has an active variant", not a real stock level.

## Rules

- Search results are tenant-scoped; cross-tenant requests return **404**, not 403.
- Public search returns only published, active, visible catalog items with active priced variants.
- Query logging is asynchronous (`LogSearchQueryJob` on `default` queue) — never blocks the search response.
- `SearchQueryLog` has no `updated_at` (immutable append-only log).
- Search analytics (`search_query_logs`) are tenant-scoped; platform admin can view cross-tenant logs via the admin surface.

## Dependencies

`Product` (via `ProductServiceInterface` + `ProductFilter`), `Tenant`, `BaseModule` (BaseService/BaseFormRequest/CustomBaseRepository).

## ACL Keys

| Surface | Config | Keys |
|---|---|---|
| Admin | `acl.php` | `search-query-log.show` |
| Tenant | `tenant_acl.php` | `search-query-log.show` |
| Vendor | — | None (no vendor surface) |

`tenant_acl.php` is merged into the global **`tenant-acl`** config key (hyphen),
because that is what `App\Helpers\Core::getTenantACL()` reads. Merging it under
`tenant_acl` hides the permission from the tenant role editor.

## Tests

| File | Coverage |
|---|---|
| `SearchControllerTest` | Guest header resolution, tenant scoping, published-only visibility, relevance ordering, validation, job dispatch |
| `SearchFilterTest` | Each filter dimension in isolation and combined, pagination envelope, invalid-input rejection |
| `SearchQueryLogTest` | Job → DB row, zero-result logging, model casts, tenant/admin query-log endpoints, cross-tenant 404 |

Tests registered in `phpunit.xml` under `Search` testsuite. **Not executed** (human override).

## TODOs (Future Phases)

- [ ] Choose Scout driver (Meilisearch, Typesense, or MySQL FULLTEXT) based on data.
- [ ] Add autocomplete endpoint (`GET /api/user/v1/search/autocomplete?q=`).
- [ ] Add synonym and typo configuration per tenant and locale.
- [ ] Define reindex-all console command for backfill/recovery.
- [ ] Add search event tracking for click, conversion, and zero-result analytics.
- [ ] Centralize storefront tenant-resolution helper (currently duplicated in Product and Search controllers).

---
## Search — Business Feature Brief

### Problem & outcome

Buyers can't find products: no full-text search, facets, or autocomplete exists, and naive `LIKE` queries won't scale or rank. Outcome: tenant-isolated search indexes that mirror catalog visibility rules (published + active + vendor-approved only), with facets, typo tolerance, and zero-result analytics feeding merchandising.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| Guest / User | public / `auth:user-api` | Search, facets | One tenant's published catalog |
| Tenant Admin | `auth:tenant-api` | Query log (zero-result report) | Own tenant |
| Vendor Admin | `auth:vendor-api` | None in MVP | — |
| Platform Admin | `auth:admin-api` | Cross-tenant query log | All tenants |

### User stories (Phase-1 MVP)

- As a **buyer**, I want to search products by keyword with optional category/brand/price/in-stock filters, so that I find products fast.
  - Acceptance: results only contain the current tenant's published products; guest access via X-Tenant-ID header; results ordered by relevance.
- As a **tenant admin**, I want to see search query logs (including zero-result queries), so that I can optimize my catalog.
  - Acceptance: query log scoped to own tenant; filterable by zero-results-only and date range.
- As a **platform admin**, I want to view search query logs across all tenants, so that I can monitor platform-wide search patterns.

### Marketplace-specific scenarios

- **Multi-vendor tenant** — all approved vendor products appear in search results.
- **Vendor on multiple tenants** — products appear per-tenant with tenant-scoped visibility rules.

### Data ownership

| Entity | tenant_id | vendor_id | Global |
|--------|-----------|-----------|--------|
| `search_query_logs` | ✅ | — | — |

### Notifications & audit

None to end users.

### Risks & edge cases

DB-level `LIKE` search won't scale to very large catalogs — Scout/Meilisearch is the planned upgrade path. SearchQueryLog table grows unbounded; a retention/cleanup strategy is needed.

### Open decisions

1. Engine: Laravel Scout + Meilisearch (recommended) vs. Typesense vs. MySQL FULLTEXT?
2. Are CMS/FAQ documents in a future phase scope?
3. Index-per-tenant vs. single index with mandatory `tenant_id` filter (cost vs. isolation trade-off)?

## Tenancy Ownership (Feature 077)

Search query logs are `T`; queued logging carries an explicit non-null tenant ID.

### Storefront filters and search provider

The default search provider is the SQL Product filter with translated substring matching and relevance ordering. `minRating`, `attributeValueId`, `vendorId`, category, brand, checkout-location stock and price bounds share the product publication policy. Search analytics continue through the queued query log. A future external index must partition documents and queries by the resolved tenant, remove unpublished and suspended-vendor offers, and recheck visibility in the database before returning results. The running application requires no external search cluster.


#### Indexed catalog search on MySQL

After running the Product keyword-index migration, set `SEARCH_KEYWORD_DRIVER=mysql_fulltext` to use InnoDB’s natural-language index over translated names, slugs and descriptions. Exact SKU and product slug matches come first. Subsequent results use the best matching translation, with product ID as a stable tie-breaker. Product visibility, operator approval, tenant and facet filters still apply to the outer product query. Index updates follow translation writes automatically. Short terms and stopwords follow the server's full-text settings. Use the default `like` driver for substring matching or before rolling the migration back. SQLite uses the existing substring filter. The opt-in MySQL fixture exercises the migration, Arabic-capable text schema, rank ordering and tenant/publication constraints. [MySQL natural-language search](https://dev.mysql.com/doc/refman/8.0/en/fulltext-natural-language.html)
