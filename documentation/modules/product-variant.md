# Product Variant Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Product\App\Variant`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:vendor`, public
**Route files**: `tenant-api.php`, `vendor-api.php`, `public-api.php`
**Priority**: P1 - required for purchasable catalog items

## Responsibility

Defines sellable product variations such as size, color, pack, and material. Parent products describe the catalog page; variants carry SKU, price, inventory identity, physical dimensions, barcode, and purchasability.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `ProductVariant` | `product_variants` | `tenant_id`, `product_id`, `sku`, `name`, `price`, `compare_at_price`, `cost_price`, `weight`, `image_id`, `is_active`, `sort_order` |
| `ProductVariantAttribute` | `product_variant_attributes` | `variant_id`, `attribute_value_id` |

## Database Tables

### `product_variants`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `product_id` | bigint unsigned | FK → products, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `sku` | varchar | — |
| `name` | varchar | — |
| `price` | decimal(10,2) | default `0` |
| `compare_at_price` | decimal(10,2) | nullable |
| `cost_price` | decimal(10,2) | nullable |
| `weight` | decimal(10,3) | nullable |
| `image_id` | bigint unsigned | nullable; soft ref (no FK) |
| `is_active` | tinyint unsigned | default `1` |
| `sort_order` | integer | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, sku)`. Indexes: `INDEX(product_id)`, `INDEX(tenant_id, is_active)`

---

### `product_variant_attributes`

| Column | Type | Notes |
|---|---|---|
| `variant_id` | bigint unsigned | PK (composite); FK → product_variants, cascade |
| `attribute_value_id` | bigint unsigned | PK (composite); FK → attribute_values, cascade |

Primary key: `(variant_id, attribute_value_id)`

---

## Rules

- Cart, wishlist, inventory, order, refund, and return lines reference variants.
- SKU uniqueness is tenant-scoped: `UNIQUE(tenant_id, sku)`.
- Vendor admins can manage only variants for products owned by their vendor and current tenant.
- Variant deletion is soft or blocked once it has order, inventory, or return history.

## TODOs

- [ ] Add deterministic variant generation from attribute matrices.
- [ ] Add barcode and external ERP SKU mapping.
- [ ] Add variant-level image, dimension, tax class, and shipping override support.
