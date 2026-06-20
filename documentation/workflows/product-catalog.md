# Product Catalog Workflow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Catalog Setup (Tenant Admin)

```mermaid
flowchart TD
  A[Tenant admin logs in] --> B[Create / import Categories]
  B --> C[Build category tree with translations and slugs]
  C --> D[Create Brands with logo and description]
  D --> E[Optionally onboard Vendors and await approval]
  E --> F[Create Products]
  F --> G{Product type?}
  G -->|simple| H[Set SKU, price, stock on product]
  G -->|variable| I[Define Attribute groups and values]
  I --> J[Auto-generate Variant matrix]
  J --> K[Customize SKU / price / stock per variant]
  K --> L[Upload product media]
  L --> M[Assign categories and brand]
  M --> N[Add translations]
  N --> O{Ready to publish?}
  O -->|yes| P[Set status = active, published_at = now]
  O -->|no| Q[Leave as draft or schedule publish date]
  P --> R[Product visible on storefront]
```

## Price Resolution at Storefront

```
1. Is there an active flash sale for this variant?
   → YES: use flash_sale_products.sale_price
   → NO: continue

2. Does the customer qualify for a tier price?
   → YES: use product_prices.price (wholesale / member)
   → NO: continue

3. Use product_variants.price (regular price)
```

This resolution happens in `FlashSalePriceResolver::resolve($variantId, $tenantId)`.
It is called by the Cart, Checkout, and Public product detail services.

## Product Publishability Rules

A product appears on the storefront only when **all** of the following are true:

| Condition | How Enforced |
|---|---|
| `products.status = active` | DB query filter |
| `products.published_at <= NOW()` | DB query filter |
| At least one `product_variants.is_active = true` | Eager loaded check |
| Variant has `price > 0` | Eager loaded check |
| `tenant_id` matches current tenant | `BelongsToTenant` trait global scope |

## Category Tree

Categories use a **closure table** (`category_closures`) for efficient tree queries:

```
categoryService->getTree($tenantId)
  → SELECT all categories WHERE tenant_id = ?
  → JOIN category_closures to build parent-child map
  → Return nested array/collection

categoryService->getDescendantIds($categoryId)
  → SELECT descendant_id FROM category_closures WHERE ancestor_id = ?
  → Used when filtering products by parent category (include all sub-categories)
```

Maximum tree depth: 5 levels.

## Public Catalog API Filtering

`GET /api/public/products` supports:
```
category_id   → include all descendant categories
brand_id
vendor_id
min_price / max_price
attributes[color]=Red&attributes[size]=M   → variant attribute filter
in_stock=true   → only variants with available > 0
sort=price_asc|price_desc|newest|popular
q=search term   → full-text search
per_page=15&page=1
```

## Product Search Strategy

**Phase 1** (DB full-text):
```sql
MATCH(product_translations.name, product_translations.description)
AGAINST(:query IN BOOLEAN MODE)
WHERE tenant_id = ?
```

**Phase 2** (Scout + Meilisearch):
- Index per tenant: `products_{tenant_id}`
- Auto-sync via `SyncProductSearchIndexJob` on product create/update/delete/publish
- Filters: category, brand, price range, attribute values, in_stock

## Import/Export

| Operation | Endpoint | Job | Queue |
|---|---|---|---|
| Import products | `POST /api/tenant/products/import` | `ImportProductsJob` | `imports` |
| Export products | `GET /api/tenant/products/export` | `ExportProductsJob` | `exports` |

Import supports: product name (all locales), slug, type, SKU, price,
categories, brand, vendor, status, variant definitions.
Errors are collected per row and reported in the completion notification.
