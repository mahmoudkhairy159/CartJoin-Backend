# Search Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Search`
**Guards**: public, `auth:user-api`, `auth:tenant-api`
**Route files**: `user-api.php`, `tenant-api.php`
**Priority**: P1 - product discovery

## Responsibility

Manages full-text search indexing, faceted filters, autocomplete, synonyms, typo tolerance, search analytics, and zero-result handling. Search indexes mirror tenant-scoped catalog visibility and vendor approval rules.

## Indexes

| Index | Documents |
|---|---|
| `products_{tenant_id}` | active products and variants visible for one tenant |
| `categories_{tenant_id}` | active category navigation and aliases |
| `cms_{tenant_id}` | published CMS pages and FAQs |
| `suggestions_{tenant_id}` | autocomplete terms, brands, categories, popular queries |

## Key Entities

| Model | Table | Purpose |
|---|---|---|
| `SearchQueryLog` | `search_query_logs` | `tenant_id`, `user_id?`, `query`, `result_count`, `clicked_product_id?`, `converted` — feeds zero-result and analytics reporting |
| `SearchSynonym` | `search_synonyms` | `tenant_id`, `term`, `synonyms[]`, `locale` |

Product/category/CMS documents themselves are **not** stored in MySQL; they
are synced into the Scout driver's index from their owning module.

## Key Workflows

1. **Index sync** — `SyncProductSearchIndexJob` (queued, idempotent) fires
   from a `Product`/`ProductVariant` model observer on any create/publish/
   price/stock/status change and upserts the Scout document.
2. **Query** — `SearchService::search()` builds a Scout query scoped to
   `tenant_{id}`, applies facet filters (category, brand, price range,
   in-stock, rating), applies typo tolerance, and paginates.
3. **Autocomplete** — lightweight prefix query against the `suggestions_{tenant_id}`
   index, cached per tenant + locale + prefix for a short TTL.
4. **Zero-result capture** — every query with `result_count = 0` is logged
   to `search_query_logs` for merchandising review.
5. **Removal** — unpublishing, deactivating, or vendor-suspending a product
   removes it from the index via the same observer (not a separate job).

## API Endpoints (planned)

```
GET /api/user/v1/search                    query, filters[category,brand,price_min,price_max,in_stock], sort, page
GET /api/user/v1/search/autocomplete       q
GET /api/tenant/v1/search/analytics        tenantPermission:search.analytics — zero-result & top-query report
```

## Rules

- Search documents include `tenant_id` and never mix tenant data in a shared query without filters.
- Vendor products are indexed only when the vendor is approved for the tenant (`tenant_vendors.status = approved`).
- Index updates are asynchronous and idempotent — replaying a sync job must not create duplicate documents.
- Public search returns only published, active, visible catalog items.
- Search analytics (`search_query_logs`) are tenant-scoped; platform admin can view cross-tenant trends only through an explicit aggregate report.

## Dependencies

`Product`, `Category`, `Brand`, `CMS`, `Vendor` (approval status), `Tenant`.

## TODOs

- [ ] Choose Scout driver, preferably Meilisearch or OpenSearch for faceting.
- [ ] Add search event tracking for query, result count, click, conversion, and zero result.
- [ ] Add synonym and typo configuration per tenant and locale.
- [ ] Define reindex-all console command for backfill/recovery.

---

## Search — Business Feature Brief

### Problem & outcome

Buyers can't find products: no full-text search, facets, or autocomplete exists, and naive `LIKE` queries won't scale or rank. Outcome: tenant-isolated search indexes that mirror catalog visibility rules (published + active + vendor-approved only), with facets, typo tolerance, and zero-result analytics feeding merchandising.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| Guest / User | public / `auth:user-api` | Search, facets, autocomplete | One tenant's published catalog |
| Tenant Admin | `auth:tenant-api` | Synonyms CRUD, zero-result report, reindex trigger | Own tenant |
| Vendor Admin | `auth:vendor-api` | None in MVP (their products appear when approved) | — |
| Platform Admin | `auth:admin-api` | Index health, cross-tenant reindex | All tenants |

### User stories (MVP)

- As a **buyer**, I want typo-tolerant search with category/brand/price/in-stock facets, so that I find products fast.
  - Acceptance: results only ever contain the current tenant's published products; suspended-vendor products never appear; p95 < 200ms.
- As a **tenant admin**, I want zero-result queries reported, so that I can add synonyms or products.
  - Acceptance: synonym save reflects in results without full reindex.
- As a **platform admin**, I want a rebuild command per tenant (`search:reindex {tenant}`), so that index drift is recoverable.

### Marketplace-specific scenarios

- **Multi-vendor tenant** — vendor suspension (pivot status change) must purge that vendor's products from the tenant index within one queue cycle.
- **Vendor on multiple tenants** — the same product concept may exist per tenant with different prices/visibility; each tenant index holds its own document.

### Data ownership

| Entity | tenant_id | vendor_id | Global |
|--------|-----------|-----------|--------|
| `search_query_logs` | ✅ | — | — |
| `search_synonyms` | ✅ | — | — |
| index documents | per-tenant index | ✅ attribute on doc (for purge) | — |

### Notifications & audit

None to end users. Index-sync job failures alert platform admin. Audit: synonym changes, manual reindex triggers.

### KPIs / reports

Zero-result rate, search→click CTR, search→conversion, index freshness lag.

### Risks & edge cases

Index/DB drift after failed jobs (nightly reconciliation count check); price/stock staleness in documents (index display fields only, re-resolve price server-side at cart); cross-tenant leakage via shared engine (index-per-tenant naming + scoped API keys if Meilisearch).

### Open decisions

1. Engine: Laravel Scout + Meilisearch (recommended) vs. Typesense vs. MySQL FULLTEXT for MVP?
2. Are CMS/FAQ documents in MVP scope or Phase 2?
3. Index-per-tenant vs. single index with mandatory `tenant_id` filter (cost vs. isolation trade-off)?
