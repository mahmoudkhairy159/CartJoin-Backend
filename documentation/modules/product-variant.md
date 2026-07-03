# Product Variant Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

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

---

## ProductVariant — Business Feature Brief

### Problem & outcome

Nothing is purchasable until variants exist: carts, stock, and order lines all key on a variant, not a product. Outcome: every variable product gets a generated, individually editable variant matrix with tenant-scoped SKUs; simple products get exactly one implicit variant so downstream modules have a single reference type.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| Tenant Admin | `auth:tenant-api` | Variant CRUD + matrix generation on tenant-owned products | Own tenant |
| Vendor Admin | `auth:vendor-api` | Variant CRUD + matrix generation on own products only | Own vendor + current tenant |
| User / Guest | public | Read active variants of published products | One tenant |
| Platform Admin | `auth:admin-api` | Read/moderate cross-tenant | All tenants |

### User stories (MVP)

- As a **vendor admin**, I want Color × Size matrix generation with auto-SKUs, so that a 24-variant product takes minutes, not hours.
  - Acceptance: Cartesian generation is deterministic and idempotent (re-running skips existing combos); SKU collisions within the tenant → 422 naming the conflict.
- As a **tenant admin**, I want deletion of history-referenced variants blocked, so that order records never dangle.
  - Acceptance: variant referenced by `order_items`/`inventory_movements` returns 409 with "deactivate instead" guidance.
- As a **buyer**, I want out-of-stock combinations visibly disabled, so that I don't dead-end at checkout.

### Marketplace-specific scenarios

- **Multi-vendor tenant** — SKU uniqueness is per tenant, spanning vendors: two vendors cannot claim the same SKU in one tenant (open decision below if this is too strict).
- **Vendor on multiple tenants** — the "same" item is a separate variant row per tenant; vendors may reuse their SKU across tenants.

### Notifications & audit

Notify vendor/tenant admin when a variant is deactivated by moderation. Audit: price and status changes per variant.

### KPIs / reports

Variants per product distribution, orphaned-attribute cleanup count, generation adoption.

### Risks & edge cases

Attribute-value deletion with live variants (block); matrix explosion (cap combinations per product, e.g. 250); simple→variable conversion with existing order history (create the implicit variant retroactively, never mutate old order lines).

### Open decisions

1. SKU uniqueness: per tenant (current design) or per (tenant, vendor)?
2. Where do attribute definitions live — Core (current `colors`/`tags` precedent) or a dedicated Attribute domain inside Product?
