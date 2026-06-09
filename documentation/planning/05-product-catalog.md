# 05 — Product Catalog Architecture

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Catalog Entity Overview

```
Category (tree)
  └── Product
        ├── belongs to Brand (optional)
        ├── belongs to Vendor (optional)
        ├── has many ProductImages
        ├── has many ProductVariants
        │     ├── has many InventoryBalances
        │     └── has many ProductVariantAttributes → AttributeValues → Attributes
        └── many-to-many Categories
```

---

## Product Types

| Type | Description | Variants |
|---|---|---|
| `simple` | Single SKU, one price, one stock level | No variants; the product itself is the purchasable unit |
| `variable` | Multiple configurations (size, color) | Variants are the purchasable units |

A `simple` product stores price and SKU directly on `products`.
A `variable` product has no direct price/SKU; it delegates to `product_variants`.

For cart and order operations, always reference `product_variants`. For `simple`
products, auto-create a default variant (or use a `ProductVariantResolver` service
that returns the single variant when a simple product is referenced).

---

## Category Tree

Use a **closure table** pattern (`category_closures`) for efficient ancestor /
descendant queries without recursive CTEs. This avoids N+1 queries when building
the full category tree for storefront menus.

```
category_closures: (ancestor_id, descendant_id, depth)
  -- self-reference: every category has (id, id, 0)
  -- parent→child: (parent_id, child_id, 1)
  -- grandparent→grandchild: (grandparent_id, child_id, 2)
```

**CategoryService** methods:
- `getTree(tenant_id)` — full hierarchy
- `getChildren(category_id)` — direct children
- `getAncestors(category_id)` — breadcrumb path
- `getDescendantIds(category_id)` — for product filtering by parent category

Maximum recommended tree depth: **5 levels**.

---

## Product Variant & Attribute Architecture

### Attribute Groups → Attributes → Attribute Values
```
Size Group
  └── Attribute: "Size"
        ├── Value: "S"
        ├── Value: "M"
        └── Value: "L"

Color Group
  └── Attribute: "Color"
        ├── Value: "Red" (#FF0000)
        └── Value: "Blue" (#0000FF)
```

### Variant Matrix
For a product with Size (S, M, L) × Color (Red, Blue):
```
Variant "Red / S"  → sku: PROD-001-R-S, price: 29.99
Variant "Red / M"  → sku: PROD-001-R-M, price: 29.99
Variant "Blue / L" → sku: PROD-001-B-L, price: 34.99
```

Each variant has its own: SKU, price, compare-at price, cost price, weight,
image override, active flag, and inventory balance per location.

**Auto-generate variants**: The `ProductVariantGeneratorService` takes the
attribute selection matrix and generates all combinations. The tenant admin
then customizes prices and SKUs per variant.

---

## Pricing Strategy

| Price Field | Purpose |
|---|---|
| `price` | Active selling price (used at checkout) |
| `compare_at_price` | Original price (shown as strikethrough for promotions) |
| `cost_price` | Internal cost for margin reporting (never shown to customers) |

### Price Resolution Order at Checkout

```
1. Check active flash_sale_products for this variant
   → if found and sale is active: use flash_sale_products.sale_price

2. Check product_prices for tier pricing (wholesale / member)
   → if customer qualifies: use tier price

3. Fall back to product_variants.price
```

Never use a price from the client request body. Always resolve server-side.

---

## Product Status & Publishing Workflow

```
draft → active (published, storefront-visible)
      → inactive (manually deactivated, hidden)
      → archived (no longer sold, permanently hidden)
```

A product is storefront-visible ONLY when ALL of the following are true:
- `products.status = active`
- `products.published_at IS NOT NULL AND published_at <= NOW()`
- The product has at least one active variant with `price > 0`
- The product belongs to the current tenant

A product is **purchasable** ONLY when additionally:
- The resolved variant has `inventory_balances.available > 0`
  (or `allow_backorder = true` on the variant)

---

## Slug & SKU Conventions

| Field | Scope | Uniqueness |
|---|---|---|
| `products.slug` | Per tenant | `UNIQUE(tenant_id, slug)` |
| `categories.slug` | Per tenant | `UNIQUE(tenant_id, slug)` via translation table |
| `brands.slug` | Per tenant | `UNIQUE(tenant_id, slug)` |
| `product_variants.sku` | Per tenant | `UNIQUE(tenant_id, sku)` |

SKU auto-generation: `{TENANT_CODE}-{PRODUCT_CODE}-{VARIANT_SUFFIX}`
Slugs auto-generated from name, de-duped with numeric suffix if collision.

---

## Product Media

`product_images` stores all media. Rules:
- Each product has one `is_primary = true` image (the main listing image).
- Variants may override the product image via `image_id` FK.
- `sort_order` controls gallery display order.
- Store only the file path; generate full URL via `UploadFileTrait::getFileUrl`.
- Image processing (thumbnails, WebP conversion) should be a queued job
  triggered after upload.

---

## Catalog API Structure (Storefront)

Public APIs for browsing (no auth required, tenant context from domain/header):

```
GET /api/public/categories               — tree
GET /api/public/categories/{slug}        — single + products
GET /api/public/brands                   — list
GET /api/public/products                 — paginated list w/ filters
GET /api/public/products/{slug}          — single product detail w/ variants
GET /api/public/search?q=keyword         — product search
GET /api/public/flash-sales/active       — current active flash sale
```

Filtering parameters for product list:
- `category_id`, `brand_id`, `vendor_id`
- `min_price`, `max_price`
- `attributes[color]=Red&attributes[size]=M`
- `in_stock=true`
- `sort=price_asc|price_desc|newest|popular`

---

## Search Strategy

Phase 1: Use database full-text search (`MATCH AGAINST` on MySQL / `tsvector` on
PostgreSQL) on `product_translations.name` and `product_translations.description`.

Phase 2: Integrate Laravel Scout with Meilisearch or Algolia for tenant-scoped
product indexing. Scout index name includes `tenant_id` prefix for isolation.

---

## Localization / Translations

All customer-facing product fields use the `astrotomic/laravel-translatable`
package (already installed based on Tenant model). Each translatable model has
a `*_translations` table.

Fallback locale: configured per tenant in `tenant_settings.locale`.
Missing translations fall back to the platform default locale.

Translatable fields per model:
- `Product`: name, slug, description, short_description, meta_title, meta_description
- `Category`: name, slug, description, meta_title, meta_description
- `Brand`: name, description
- `Banner`: title, subtitle, cta_text
- `FAQ`: question, answer
- `FaqCategory`: name
