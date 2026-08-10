# Recommendation Engine Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented (2026-08-06) — all seven documented rails built (related, frequently-bought-together, recently-viewed, tenant curation, cold-start bestsellers, content-based personalized, trending) with serve-time re-validation. Only ML / collaborative-filtering / embeddings remain deferred (P3, per the Brief below). See `specs/070-recommendation-engine/` and the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\RecommendationEngine`
**Guards**: public, `auth:user-api`, `auth:tenant-api`
**Route files**: `user-api.php`, `tenant-api.php`
**Priority**: P3 - personalization and merchandising

## Responsibility

Provides product recommendations such as related products, frequently bought together, personalized picks, recently viewed, trending products, and tenant-curated placements. The first version should be rules-based and cacheable before introducing ML pipelines.

## Sources

| Source | Use |
|---|---|
| Product categories and attributes | Similar items and alternatives |
| Order items | Frequently bought together and co-purchase graphs |
| Wishlist/cart activity | Interest signals |
| Search queries | Popular discovery trends |
| Tenant curation | Manual boosts, exclusions, pinned products |

## Key Entities

| Model | Table | Purpose |
|---|---|---|
| `ProductRelation` | `product_relations` | `tenant_id`, `product_id`, `related_product_id`, `type` (`similar`/`frequently_bought`/`curated`), `score`, precomputed by nightly job |
| `RecommendationExclusion` | `recommendation_exclusions` | `tenant_id`, `product_id`, `scope` (`all`/`similar`/`fbt`) — tenant-curated opt-outs |
| `RecentlyViewed` | Redis list (not a DB table) | `tenant:{id}:user:{id}:recently_viewed` — capped list, TTL 30 days |

## Key Workflows

1. **Related products** — `RelatedProductsJob` (nightly) computes
   category/attribute-similarity scores per tenant and writes top-N rows to
   `product_relations` (`type = similar`).
2. **Frequently bought together** — `FrequentlyBoughtTogetherJob` (nightly)
   mines confirmed `order_items` co-occurrence within a tenant and writes
   `type = frequently_bought` rows.
3. **Recently viewed** — `ProductViewedListener` pushes the product id onto
   the user's Redis list on each product-detail view (capped, deduped).
4. **Serving** — `RecommendationService::forProduct()` /
   `::forUser()` reads precomputed rows (or Redis for recently-viewed),
   filters by current publish/stock/vendor-approval state, applies
   exclusions, and caches the response.
5. **Tenant curation** — tenant admin can pin/exclude specific products per
   placement (product page, cart page, homepage) via `RecommendationExclusion`
   and a `curated` relation type.

## API Endpoints (planned)

```
GET /api/user/v1/products/{id}/related              similar + frequently-bought-together
GET /api/user/v1/recommendations/recently-viewed
GET /api/user/v1/recommendations/personalized        auth required
PUT /api/tenant/v1/recommendations/exclusions        tenantPermission:recommendations.manage
```

## Rules

- Recommendation queries are always tenant-scoped.
- Vendor visibility and approval status are checked before recommending vendor products.
- User personalization uses tenant-local behavior only — no cross-tenant signal leakage.
- Never recommend inactive, unpublished, out-of-policy, or unavailable (zero-stock, unless backorder-enabled) products.
- Precomputed relation rows are re-validated against live product status at serve time (a nightly job's snapshot can go stale within the day).

## Dependencies

`Product`, `Order`, `Wishlist`, `Cart`, `Search`, `Vendor` (approval status), `Tenant`.

## TODOs

- [ ] Start with related-products and frequently-bought-together jobs.
- [ ] Add cache keys by tenant, locale, User segment, and product.
- [ ] Add exclusion rules for restricted or hidden products.
- [ ] Evaluate collaborative filtering (P3, post-MVP) once order volume justifies it.

---

## RecommendationEngine — Business Feature Brief

> **Deferred — P3.** Documented for planning completeness; not scheduled before Phase 14.

### Problem & outcome

"Related products", "bought together", and personalized rails lift AOV — but need behavioral data volume that doesn't exist pre-launch. Outcome (when built): batch-computed recommendation sets per tenant (co-occurrence + content similarity first, ML later), served from cache, with rule-based merchandising overrides.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Guest / User | public | Sees rails on product/cart pages | One tenant, published items |
| Tenant Admin | `auth:tenant-api` | Pin/block items per rail, view performance | Own tenant |
| Vendor Admin | — | None (organic placement only, fairness rule) | — |

**MVP-when-scheduled:** co-occurrence "bought together" from order history — acceptance: recommendations never include unpublished/out-of-stock/suspended-vendor items (filter at serve time, not just compute time); cold-start falls back to category bestsellers.

**Risks / open decisions:** popularity feedback loops (diversity injection), marketplace fairness across vendors (no pay-for-placement without disclosure). Open: build vs. buy (hosted rec API)? event pipeline prerequisite (Search query logs + order lines may suffice initially).

## Tenancy Ownership (Feature 077)

Relations, exclusions, metrics, and rankings are `T`; every raw aggregation carries an explicit tenant predicate.
