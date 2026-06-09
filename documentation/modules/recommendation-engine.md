# Recommendation Engine Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\RecommendationEngine`
**Guards**: public, `auth:api`, `auth:tenant-admin`
**Route files**: `public-api.php`, `api.php`, `tenant-api.php`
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

## Rules

- Recommendation queries are always tenant-scoped.
- Vendor visibility and approval status are checked before recommending vendor products.
- Customer personalization uses tenant-local behavior only.
- Never recommend inactive, unpublished, out-of-policy, or unavailable products.

## TODOs

- [ ] Start with related-products and frequently-bought-together jobs.
- [ ] Add cache keys by tenant, locale, customer segment, and product.
- [ ] Add exclusion rules for restricted or hidden products.
