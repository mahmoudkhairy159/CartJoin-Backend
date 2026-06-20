# Product Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Product`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:vendor`, `auth:api`, public
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `api.php`, `public-api.php`
**Priority**: P1 — core catalog module; depends on Category and Brand

## Responsibility

The largest catalog module. Manages the full product lifecycle: creation,
variant generation, attribute management, media uploads, pricing, translations,
publishing workflow, and import/export. Products are always tenant-scoped and
purchasable only when active, published, priced, and in stock.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Product` | `products` | `tenant_id`, `vendor_id`, `brand_id`, `type` (simple\|variable), `status`, `sku`, `slug`, `image`, `sort_order`, `is_featured`, `weight`, `published_at` |
| `ProductTranslation` | `product_translations` | `product_id`, `locale`, `name`, `slug`, `description`, `short_description`, `meta_title`, `meta_description` |
| `ProductVariant` | `product_variants` | `product_id`, `tenant_id`, `sku`, `name`, `price`, `compare_at_price`, `cost_price`, `weight`, `image_id`, `is_active`, `sort_order` |
| `ProductImage` | `product_images` | `product_id`, `variant_id`, `path`, `alt_text`, `sort_order`, `is_primary` |
| `AttributeGroup` | `attribute_groups` | `tenant_id`, `name`, `sort_order` |
| `Attribute` | `attributes` | `tenant_id`, `attribute_group_id`, `name`, `type` (select\|text\|color\|boolean), `is_filterable`, `is_required`, `sort_order` |
| `AttributeValue` | `attribute_values` | `attribute_id`, `label`, `value`, `color_hex`, `sort_order` |
| `ProductVariantAttribute` | `product_variant_attributes` | `variant_id`, `attribute_value_id` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `ProductServiceInterface` | `ProductService` |
| `ProductVariantServiceInterface` | `ProductVariantService` |
| `ProductMediaServiceInterface` | `ProductMediaService` |

### Key Service Methods — ProductService
- `list(array $filters): LengthAwarePaginator`
- `create(array $data): Product`
- `update(Product $product, array $data): Product`
- `delete(Product $product): bool`
- `publish(Product $product): Product` — sets `status = active`, `published_at = now()`
- `unpublish(Product $product): Product` — sets `status = inactive`

### Key Service Methods — ProductVariantService
- `generate(Product $product, array $attributeMatrix): Collection` — auto-generates all variant combinations
- `updateVariant(ProductVariant $variant, array $data): ProductVariant`
- `deleteVariant(ProductVariant $variant): bool`

### Key Service Methods — ProductMediaService
- `upload(Product $product, UploadedFile $file, array $meta): ProductImage`
- `reorder(Product $product, array $orderedIds): void`
- `delete(ProductImage $image): bool`

## Price Resolution Order

```
1. Active flash_sale_products for this variant (time-boxed, stock-limited)
2. product_prices tier match (wholesale / member price)
3. product_variants.price (regular price)
```

Price is always resolved server-side in `FlashSalePriceResolver`. Never trust
a client-submitted price.

## Product Publishability Rules

A product is storefront-visible only when ALL of the following are true:
- `products.status = active`
- `products.published_at IS NOT NULL AND published_at <= NOW()`
- At least one `product_variants.is_active = true` with `price > 0`
- `tenant_id` matches current tenant (enforced by `BelongsToTenant` trait)

## ACL Permission Keys (`config/acl.php`)

```
catalog.products.show
catalog.products.create
catalog.products.update
catalog.products.destroy
catalog.products.publish
catalog.products.export
catalog.products.import
catalog.attributes.manage
```

## API Endpoints

```
// Admin surface (moderation)
GET              /api/admin/products
GET|PUT|DELETE   /api/admin/products/{product}

// Tenant admin surface
GET|POST         /api/tenant/products
GET|PUT|DELETE   /api/tenant/products/{product}
POST             /api/tenant/products/{product}/publish
POST             /api/tenant/products/{product}/unpublish
GET|POST         /api/tenant/products/{product}/variants
PUT|DELETE       /api/tenant/products/{product}/variants/{variant}
POST             /api/tenant/products/{product}/images
DELETE           /api/tenant/products/{product}/images/{image}
PUT              /api/tenant/products/{product}/images/reorder
POST             /api/tenant/products/import
GET              /api/tenant/products/export
GET|POST         /api/tenant/attributes
GET|PUT|DELETE   /api/tenant/attributes/{attribute}

// Public surface (storefront)
GET              /api/public/products                  (paginated, filterable)
GET              /api/public/products/{slug}           (detail + variants + images)
GET              /api/public/search?q=keyword
```

### Public Product List Filters
`category_id`, `brand_id`, `vendor_id`, `min_price`, `max_price`,
`attributes[color]=Red`, `in_stock=true`,
`sort=price_asc|price_desc|newest|popular`

## Database Tables

### `attribute_groups`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `name` | varchar | — |
| `sort_order` | integer | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`

---

### `attributes`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `attribute_group_id` | bigint unsigned | nullable; FK → attribute_groups, set null |
| `name` | varchar | — |
| `type` | enum(select, text, color, boolean) | default `select` |
| `is_filterable` | tinyint unsigned | default `0` |
| `is_required` | tinyint unsigned | default `0` |
| `sort_order` | integer | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`, `INDEX(attribute_group_id)`

---

### `attribute_values`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `attribute_id` | bigint unsigned | FK → attributes, cascade |
| `label` | varchar | — |
| `value` | varchar | — |
| `color_hex` | varchar(7) | nullable |
| `sort_order` | integer | default `0` |

Indexes: `INDEX(attribute_id)`

---

### `products`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `vendor_id` | bigint unsigned | nullable; soft ref (no FK) |
| `brand_id` | bigint unsigned | nullable; soft ref (no FK) |
| `type` | enum(simple, variable) | default `simple` |
| `status` | enum(draft, active, inactive, archived, under_review) | default `draft` |
| `sku` | varchar | nullable |
| `slug` | varchar | nullable |
| `image` | varchar | nullable |
| `sort_order` | integer | default `0` |
| `is_featured` | tinyint unsigned | default `0` |
| `weight` | decimal(10,3) | nullable |
| `weight_unit` | enum(g, kg, lb) | default `kg` |
| `width` | decimal(10,3) | nullable |
| `height` | decimal(10,3) | nullable |
| `depth` | decimal(10,3) | nullable |
| `dimension_unit` | varchar(10) | nullable |
| `tax_class_id` | bigint unsigned | nullable; soft ref (no FK) |
| `meta_title` | varchar | nullable |
| `meta_description` | text | nullable |
| `published_at` | timestamp | nullable |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `updated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `updated_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`, `INDEX(tenant_id, status)`, `INDEX(tenant_id, is_featured)`, `INDEX(tenant_id, vendor_id)`

---

### `product_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `product_id` | bigint unsigned | FK → products, cascade |
| `locale` | varchar(10) | — |
| `name` | varchar | — |
| `slug` | varchar | nullable |
| `description` | longtext | nullable |
| `short_description` | text | nullable |
| `meta_title` | varchar | nullable |
| `meta_description` | text | nullable |

Unique: `(product_id, locale)`. Indexes: `INDEX(product_id)`

---

### `product_category`

| Column | Type | Notes |
|---|---|---|
| `product_id` | bigint unsigned | PK (composite); FK → products, cascade |
| `category_id` | bigint unsigned | PK (composite); soft ref (no FK) |
| `is_primary` | tinyint unsigned | default `0` |

Primary key: `(product_id, category_id)`. Indexes: `INDEX(category_id)`

---

### `product_images`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `product_id` | bigint unsigned | FK → products, cascade |
| `variant_id` | bigint unsigned | nullable; soft ref (no FK) |
| `path` | varchar | — |
| `alt_text` | varchar | nullable |
| `sort_order` | integer | default `0` |
| `is_primary` | tinyint unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(product_id)`

---

## Import/Export

| Operation | Endpoint | Job | Queue |
|---|---|---|---|
| Import | `POST /api/tenant/products/import` | `ImportProductsJob` | `imports` |
| Export | `GET /api/tenant/products/export` | `ExportProductsJob` | `exports` |

## Observers

`ProductObserver` handles:
- Auto-generate default variant on `simple` product creation
- Bust catalog cache on status or published_at change
- Dispatch `SyncProductSearchIndexJob` on any catalog-visible change
- Dispatch `ProductPublished` / `ProductUnpublished` events on status transitions

## Dependencies

`Core`, `Tenant`, `Category`, `Brand`, `Vendor`
