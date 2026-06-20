# Category Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Category`
**Guards**: `auth:admin`, `auth:tenant-admin`, public
**Route files**: `admin-api.php`, `tenant-api.php`, `public-api.php`
**Priority**: P1 — build first in the catalog phase

## Responsibility

Manages tenant-scoped product category trees with multilingual translations,
SEO-friendly slugs, storefront visibility controls, and display ordering.
Categories form a nested hierarchy used to organise products, drive storefront
navigation, and scope coupon and promotion eligibility.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Category` | `categories` | `tenant_id`, `parent_id`, `image`, `icon`, `sort_order`, `is_active` |
| `CategoryTranslation` | `category_translations` | `category_id`, `locale`, `name`, `slug`, `description`, `meta_title`, `meta_description` |
| `CategoryClosure` | `category_closures` | `ancestor_id`, `descendant_id`, `depth` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `CategoryServiceInterface` | `CategoryService` |

### Key Service Methods
- `getTree(int $tenantId): Collection` — full nested hierarchy via closure table
- `getChildren(int $categoryId): Collection` — direct children only
- `getAncestors(int $categoryId): Collection` — breadcrumb path
- `getDescendantIds(int $categoryId): array` — all descendant IDs for product filtering
- `create(array $data): Category`
- `update(Category $category, array $data): Category`
- `delete(Category $category): bool` — fails if category has active products

## Repository

`CategoryRepository` — handles all tree queries, closure table maintenance on
create/update/delete, and translation syncing.

## ACL Permission Keys (`config/acl.php`)

```
catalog.categories.show
catalog.categories.create
catalog.categories.update
catalog.categories.destroy
catalog.categories.reorder
```

## API Endpoints

```
// Admin surface
GET|POST         /api/admin/categories
GET|PUT|DELETE   /api/admin/categories/{category}

// Tenant admin surface
GET              /api/tenant/categories          (full tree)
POST             /api/tenant/categories
GET|PUT|DELETE   /api/tenant/categories/{category}
PUT              /api/tenant/categories/reorder   { ordered_ids[] }

// Public surface (storefront)
GET              /api/public/categories           (active tree, current tenant)
GET              /api/public/categories/{slug}    (single + child categories)
```

## Database Tables

### `categories`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `parent_id` | bigint unsigned | nullable (self-referencing) |
| `image` | varchar | nullable |
| `icon` | varchar | nullable |
| `sort_order` | integer | default `0` |
| `is_active` | tinyint unsigned | default `1` |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `updated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `updated_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`, `INDEX(tenant_id, parent_id)`, `INDEX(tenant_id, is_active)`

---

### `category_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `category_id` | bigint unsigned | FK → categories, cascade |
| `locale` | varchar(10) | index |
| `name` | varchar | — |
| `slug` | varchar | — |
| `meta_title` | varchar | nullable |
| `meta_description` | text | nullable |
| `description` | text | nullable |

Unique: `(category_id, locale)`. Indexes: `INDEX(category_id)`

---

### `category_closures`

| Column | Type | Notes |
|---|---|---|
| `ancestor_id` | bigint unsigned | PK (composite) |
| `descendant_id` | bigint unsigned | PK (composite); index |
| `depth` | integer | default `0` |

Primary key: `(ancestor_id, descendant_id)`. Maintained by the repository on every create/move/delete.

---

## Database Notes

- `categories.parent_id` is `NULL` for root categories
- Maximum nesting depth: **5 levels** — enforced in `CategoryService::create()`

## Relationships

- `Category` belongs to `Tenant`
- `Category` has many `CategoryTranslation`
- `Category` has many children `Category` (self-referencing)
- `Category` belongs to many `Product` (via `product_category` pivot)
- `Category` has many `Coupon` restrictions (via `coupon_categories` pivot)

## Dependencies

`Core`, `Tenant`
