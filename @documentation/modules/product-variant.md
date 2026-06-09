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
| `ProductVariant` | `product_variants` | `tenant_id`, `product_id`, `sku`, `barcode`, `price`, `compare_at_price`, `cost_price`, `status` |
| `ProductVariantAttribute` | `product_variant_attributes` | `tenant_id`, `variant_id`, `attribute_id`, `attribute_value_id` |
| `VariantMedia` | `product_images` | `tenant_id`, `product_id`, `variant_id`, `path`, `sort_order` |
| `VariantPrice` | `product_prices` | `tenant_id`, `variant_id`, `price_list_id`, `price`, `currency` |

## Rules

- Cart, wishlist, inventory, order, refund, and return lines reference variants.
- SKU uniqueness is tenant-scoped: `UNIQUE(tenant_id, sku)`.
- Vendor admins can manage only variants for products owned by their vendor and current tenant.
- Variant deletion is soft or blocked once it has order, inventory, or return history.

## TODOs

- [ ] Add deterministic variant generation from attribute matrices.
- [ ] Add barcode and external ERP SKU mapping.
- [ ] Add variant-level image, dimension, tax class, and shipping override support.
