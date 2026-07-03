# Product Variant Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Product\App\Variant`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, public
**Route files**: `tenant-api.php`, `vendor-api.php`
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

## Key Workflows

1. **Matrix generation** — tenant/vendor admin selects attributes (e.g. Color
   × Size) on a variable product; `ProductVariantGeneratorService` produces
   the Cartesian product of `AttributeValue` combinations as draft variants
   (SKU auto-suggested, price defaulted from the parent product).
2. **Manual edit** — each generated variant can be individually priced,
   activated/deactivated, and given its own image before publish.
3. **Purchasability check** — `Cart`/`Order` call
   `ProductVariant::isPurchasable()` (active + product published + in stock
   or backorder-enabled) before allowing an add-to-cart or checkout line.
4. **Deletion guard** — deleting a variant referenced by any `order_items`,
   `inventory_movements`, or `return_items` row is blocked; the API returns
   a conflict and suggests deactivating (`is_active = 0`) instead.

## API Endpoints (planned)

```
GET    /api/tenant/v1/products/{product}/variants              tenantPermission:products.update
POST   /api/tenant/v1/products/{product}/variants/generate      { attribute_value_ids: [[...]] } — matrix generator
POST   /api/tenant/v1/products/{product}/variants               single manual variant
PUT    /api/tenant/v1/variants/{id}
DELETE /api/tenant/v1/variants/{id}                              blocked if referenced by order/inventory history
GET    /api/vendor/v1/products/{product}/variants                vendor's own products only
```

## Rules

- Cart, wishlist, inventory, order, refund, and return lines reference variants.
- SKU uniqueness is tenant-scoped: `UNIQUE(tenant_id, sku)`.
- Vendor admins can manage only variants for products owned by their vendor and current tenant.
- Variant deletion is soft or blocked once it has order, inventory, or return history.
- A product with zero active variants cannot be published to the storefront.

## Dependencies

`Product`, `Core` (attribute values), `Inventory`, `Pricing`, `Order`, `Vendor`.

## TODOs

- [ ] Add deterministic variant generation from attribute matrices.
- [ ] Add barcode and external ERP SKU mapping.
- [ ] Add variant-level image, dimension, tax class, and shipping override support.
