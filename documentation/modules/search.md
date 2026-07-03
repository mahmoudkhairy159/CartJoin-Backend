# Search Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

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
