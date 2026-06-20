# Brand Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Brand`
**Guards**: `auth:admin`, `auth:tenant-admin`, public
**Route files**: `admin-api.php`, `tenant-api.php`, `public-api.php`
**Priority**: P1 — build alongside Category in the catalog phase

## Responsibility

Manages tenant-scoped product brand records with multilingual translations,
logo media, website URL, and storefront visibility controls. Brands are used
for catalog filtering, storefront discovery, and product organisation.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Brand` | `brands` | `tenant_id`, `image`, `website_url`, `is_active`, `sort_order` |
| `BrandTranslation` | `brand_translations` | `brand_id`, `locale`, `name`, `slug`, `description` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `BrandServiceInterface` | `BrandService` |

### Key Service Methods
- `list(array $filters): LengthAwarePaginator`
- `create(array $data): Brand`
- `update(Brand $brand, array $data): Brand`
- `delete(Brand $brand): bool` — fails if brand has active products

## ACL Permission Keys (`config/acl.php`)

```
catalog.brands.show
catalog.brands.create
catalog.brands.update
catalog.brands.destroy
```

## API Endpoints

```
// Admin surface
GET|POST         /api/admin/brands
GET|PUT|DELETE   /api/admin/brands/{brand}

// Tenant admin surface
GET|POST         /api/tenant/brands
GET|PUT|DELETE   /api/tenant/brands/{brand}

// Public surface (storefront)
GET              /api/public/brands           (active brands, current tenant)
GET              /api/public/brands/{slug}    (single brand + products)
```

## Database Tables

### `brands`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `image` | varchar | nullable |
| `website_url` | varchar | nullable |
| `is_active` | tinyint unsigned | default `1` |
| `sort_order` | integer | default `0` |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `updated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `updated_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`, `INDEX(tenant_id, is_active)`

---

### `brand_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `brand_id` | bigint unsigned | FK → brands, cascade |
| `locale` | varchar(10) | index |
| `name` | varchar | — |
| `slug` | varchar | — |
| `description` | text | nullable |

Unique: `(brand_id, locale)`. Indexes: `INDEX(brand_id)`

---

## Relationships

- `Brand` belongs to `Tenant`
- `Brand` has many `BrandTranslation`
- `Brand` has many `Product`

## Dependencies

`Core`, `Tenant`
