# Category Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can belong to multiple tenants. All architecture, workflows, and permissions must enforce strict tenant isolation.

**Namespace**: `Modules\Category`
**Guards**: `admin-api`, `tenant-api`, `vendor-api`, `user-api` (public)
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P1 — catalog phase

> **Status: Implemented & Audited (033-category-audit, merged 2026-07-30).**
> Full CRUD, adjacency-list tree, translations, media, dropdown, export, and
> toggle-active are built and live across the Admin, Tenant, Vendor (read-only),
> and User (read-only) surfaces. The audit centralised tenant-scoped lookups into
> the Repository, added cross-tenant `parent_id` validation, enforced the
> documented 5-level nesting limit, consolidated API Resources behind a shared
> `BaseCategoryResource`, and wired `listForDropdown()` through the service
> layer. Feature tests written and registered (3 files, not executed per human
> override).

## Responsibility

Manages tenant-scoped product category trees with multilingual translations,
SEO-friendly slugs, image/icon media, storefront visibility, and display ordering.
Categories form a nested hierarchy (adjacency-list via `parent_id`) used to organise
products, drive storefront navigation, and scope promotions.

## Layering (mirrors Area / Faqs modules)

```
Controller → ServiceInterface → Service → Repository → Model
```

All write surfaces extend `Modules\BaseModule\App\Http\Controllers\BaseController` and
reuse the BaseModule CRUD action templates (`handleIndex`, `handleStore`, etc.).

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Category` | `categories` | `tenant_id`, `parent_id`, `image`, `icon`, `sort_order`, `is_active`, audit morphs |
| `CategoryTranslation` | `category_translations` | `category_id`, `locale`, `name`, `slug`, `meta_title`, `meta_description`, `description` |

### Hierarchy approach
Adjacency list only — `parent_id` self-reference with `parent()` / `children()` relations.
Tree rendering (`CategoryRepository::getTree()`) uses `childrenRecursive()` /
`activeChildrenRecursive()` — relations that eager-load their own `translations` and
themselves again, so the full subtree (any depth) is hydrated in one eager-load call.
No closure table, no nested set.

Maximum nesting depth is **5 levels** (enforced by `CategoryService::MAX_DEPTH`).
`createOne()` and `updateOne()` reject moves that would exceed this limit with a
`ValidationException` (translatable message `max-nesting-depth-exceeded`).

### Traits used by `Category`
`Filterable`, `HasActiveScope`, `HasFactory`, `Translatable` (astrotomic),
`TracksUserActionsTrait` (auto-stamps `created_by_*` / `updated_by_*`), `UploadFileTrait`.

## Services & Contracts

| Interface | Implementation |
|---|---|
| `Modules\Category\App\Contracts\CategoryServiceInterface` (extends `BaseServiceInterface`) | `Modules\Category\App\Services\CategoryService` |

### Key Service Methods
- `createOne(array $data): Model` — admin supplies `tenant_id`; scoped guards (tenant/user/vendor) get it stamped from the authenticated user. `created_by_*`/`updated_by_*` are stamped automatically by `TracksUserActionsTrait`, not by the service. Enforces `MAX_DEPTH` on parent assignment.
- `updateOne(array $data, int $id): bool` — `tenant_id` immutable for scoped guards (stripped from input). Enforces `MAX_DEPTH` on parent reassignment.
- `toggleIsActive(int $id, ?int $tenantId = null): bool` — optionally tenant-scoped (tenant surface passes resolved `tenantId`)
- `findOneByIdForTenant(int $id, int $tenantId, …): Model` — tenant-scoped single-record lookup (404s cross-tenant)
- `listForDropdown(array $filters, ?int $perPage)` — delegates to `CategoryRepository::listForDropdown()` (eager-loads translations)
- `getTree(int $tenantId, bool $activeOnly = true)` — nested category tree
- `export(array $filters, int $chunkSize)` — admin-only Excel export
- Inherits `getAll`, `findOneById`, `deleteOne` from `BaseService`

### Tenant isolation (Constitution Principle II)
- `tenant_id` is **never** read from the request body for `tenant-api`/`user-api`/`vendor-api` guards.
- The service resolves it from `Auth::guard(...)->user()->tenant_id` and stamps it on create.
- The Tenant controller's `requireTenantOwnership()` enforces 404 (not 403) on cross-tenant access — now delegates to `CategoryService::findOneByIdForTenant()` which scopes the query at the Repository layer.
- Vendor and User `show()` actions use `findOneByIdForTenant()` for tenant-scoped lookups.
- `parent_id` on Admin create/update is validated to belong to the same tenant as the category (cross-tenant parent → 422). Update resolves the owning tenant from the category record itself (since `tenant_id` is not in the update body).

## Repository

`CategoryRepository extends CustomBaseRepository` — `model()`, `fileFields()` (image/icon),
`countForExport()`, `toggleIsActive(int $id, ?int $tenantId = null)`, `findOneByIdForTenant(int $id, int $tenantId, …)`, `listForDropdown()` (eager-loads translations, includes `tenant_id` in select), `getTree()`.

## ACL Permission Keys

### Admin — `config/acl.php` (merged into global `acl`, checked via `permission:` middleware)
```
categories.show
categories.create
categories.update
categories.destroy
categories.export
```

### Tenant — `config/tenant_acl.php` (merged into global `tenant-acl`, checked via `tenantPermission:` middleware)
```
categories.show
categories.create
categories.update
categories.destroy
```

Vendor and User surfaces are read-only, authenticated (`auth:vendor-api` / `auth:user-api`),
and auto-scoped to the authenticated account's `tenant_id` — no ACL keys, no client-supplied `tenant_id`.

## API Endpoints

The tenant API generates omitted category slugs from each locale name on creation. A rename without a slug preserves the existing slug.

### Admin surface (`auth:admin-api`, `permission:categories.*`)
```
GET    /api/admin/v1/category/categories            list (filters: search, isActive, tenantId, parentId, dateRange)
GET    /api/admin/v1/category/categories/list-dropdown
GET    /api/admin/v1/category/categories/tree?tenant_id=...
GET    /api/admin/v1/category/categories/export
POST   /api/admin/v1/category/categories            { tenant_id, parent_id?, image?, icon?, sort_order?, is_active, <locale>.{name,slug,meta_title?,meta_description?,description?} }
GET    /api/admin/v1/category/categories/{id}
PUT    /api/admin/v1/category/categories/{id}
PATCH  /api/admin/v1/category/categories/{id}/toggle-is-active
DELETE /api/admin/v1/category/categories/{id}
```

### Tenant surface (`auth:tenant-api`, `tenantPermission:categories.*`)
```
GET    /api/tenant/v1/category/categories           (auto-scoped to authenticated tenant)
GET    /api/tenant/v1/category/categories/list-dropdown
GET    /api/tenant/v1/category/categories/tree
POST   /api/tenant/v1/category/categories           { parent_id?, image?, icon?, sort_order?, is_active, <locale>.{...} }
GET    /api/tenant/v1/category/categories/{id}
PUT    /api/tenant/v1/category/categories/{id}
PATCH  /api/tenant/v1/category/categories/{id}/toggle-is-active
DELETE /api/tenant/v1/category/categories/{id}
```

### Vendor surface (`auth:vendor-api`, read-only, tenant auto-scoped from guard)
```
GET    /api/vendor/v1/category/categories       (active only, scoped to authenticated vendor's tenant)
GET    /api/vendor/v1/category/categories/tree
GET    /api/vendor/v1/category/categories/{id}
```

### User surface (`auth:user-api`, read-only, tenant auto-scoped from guard)
```
GET    /api/user/v1/category/categories         (active only, scoped to authenticated customer's tenant)
GET    /api/user/v1/category/categories/tree
GET    /api/user/v1/category/categories/{id}
```

## Request / Response Shapes

### Create (Admin) — `POST /api/admin/v1/category/categories`
```json
{
  "tenant_id": "1",
  "parent_id": null,
  "image": null,
  "icon": null,
  "sort_order": "0",
  "is_active": "1",
  "en": { "name": "Electronics", "slug": "electronics", "meta_title": null, "meta_description": null, "description": null },
  "ar": { "name": "إلكترونيات", "slug": "إلكترونيات", "meta_title": null, "meta_description": null, "description": null }
}
```

### Resource (Admin) — `CategoryResource`
```json
{
  "id": 1,
  "tenant_id": 1,
  "parent_id": null,
  "image": "...",
  "image_url": "https://...",
  "icon": null,
  "icon_url": null,
  "name": "Electronics",
  "slug": "electronics",
  "meta_title": null,
  "meta_description": null,
  "description": null,
  "sort_order": 0,
  "is_active": 1,
  "updated_at": "2026-07-03T...",
  "created_at": "2026-07-03T...",
  "parent": null,
  "tenant": { "id": 1, "name": "Acme", "code": "acme" },
  "created_by": { "id": 1, "name": "Admin", "email": "admin@example.com" },
  "updated_by": null,
  "children": [],
  "translations": { "en": { "...": "..." }, "ar": { "...": "..." } }
}
```

`parent`, `tenant`, `created_by`, `updated_by` and `children` are only present when their
relation is eager-loaded (`whenLoaded`/`relationLoaded`). `children` is populated on the
`tree` endpoints via `Category::childrenRecursive()` / `activeChildrenRecursive()` — a
self-referencing recursive relation that eager-loads the full subtree (any depth) in one
query set instead of a single fixed level.

### Validation
- Slug uniqueness is enforced **per (tenant, locale)** at the request layer
  (custom `withValidator` rule queries `categories` + `category_translations`).
- Tenant surface rejects `tenant_id` from body; parent must belong to the same tenant.
- Admin `parent_id` on store: `Rule::exists('categories','id')->where('tenant_id', $tenantId)` (cross-tenant parent → 422).
- Admin `parent_id` on update: additionally excludes self (`->whereNot('id', $categoryId)`) to prevent self-parenting.
- Nesting depth is enforced at the Service layer (`MAX_DEPTH = 5`), not the request layer.

## API Resources

Four surface-specific `CategoryResource` classes (Admin, Tenant, Vendor, User) all extend a
shared `BaseCategoryResource` which provides `baseFields()` (id, parent_id, name, slug,
description, image_url, icon_url, sort_order). Each surface resource merges its own extras
(e.g. Admin/Tenant add tenant_id, image, icon, meta, is_active, timestamps, relations,
translations). Vendor/User resources add children only; Admin/Tenant add children with a
fallback from `childrenRecursive` → `activeChildrenRecursive`.

**Note:** `BaseCategoryResource` lives at `Modules/Category/App/resources/BaseCategoryResource.php`
(per-module root), which deviates from the per-surface `resources/{Surface}/Entity/Base{Entity}Resource.php`
pattern used by Faqs/Tenant/Currency. This is intentional — the shared base carries only the fields
common to all four surfaces and is not surface-specific.

## Test Coverage

Suite registered in `phpunit.xml` (`<testsuite name="Category">`). Three feature test files:

- `CategoryTenantScopingTest` — tenant show own (200), cross-tenant (404), missing (404),
  update/destroy cross-tenant (404), toggle scoped/cross-tenant, vendor/user show scoping,
  admin unscoped access.
- `CategoryControllerTest` — admin CRUD (create/show/update/destroy/index), 401/422,
  cross-tenant parent_id rejection on store and update, self-parenting rejection,
  same-tenant parent_id acceptance, tenant store for own tenant.
- `CategoryTreeTest` — root create succeeds, level 5 accepted, level 6 rejected, move to
  level 5 succeeds, subtree move exceeding limit rejected, move to root always succeeds,
  admin tree structure, tenant tree scoping.

Tests were **written and registered but NOT executed** (human override).

## Database Tables

### `categories`
| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `parent_id` | bigint unsigned | nullable (self-referencing adjacency list) |
| `image` | varchar | nullable |
| `icon` | varchar | nullable |
| `sort_order` | integer | default `0` |
| `is_active` | tinyint unsigned | default `1` (1 = active, values start at 1) |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `updated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `updated_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`, `INDEX(tenant_id, parent_id)`, `INDEX(tenant_id, is_active)`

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

Unique: `(category_id, locale)`. Indexes: `INDEX(category_id)`.

> Slug uniqueness per `(tenant_id, locale, slug)` is enforced in the FormRequest
> validation layer (the translations table itself has no `tenant_id` column).

## Relationships

- `Category` belongsTo `Tenant`
- `Category` belongsTo `Category` (parent, self-referencing)
- `Category` hasMany `Category` (children, self-referencing, ordered by `sort_order`)
- `Category` hasMany `Category` (childrenRecursive / activeChildrenRecursive — full subtree, any depth)
- `Category` hasMany `CategoryTranslation`
- `Category` belongsTo (morphTo, via `TracksUserActionsTrait`) `createdBy` / `updatedBy`

## Dependencies

- `Core` (`TracksUserActionsTrait`)
- `Tenant`
- `BaseModule` (`BaseController`, `BaseService`, `CustomBaseRepository`, `BaseFormRequest`, `BaseExportFile`)

## Configuration & Lang

- `config/acl.php` — admin permissions, merged into global `acl` key
- `config/tenant_acl.php` — tenant permissions, merged into global `tenant-acl` key
- `lang/en/app.php`, `lang/ar/app.php` — CRUD messages, permission labels, export messages

## Tenancy Ownership (Feature 077)

Categories are `T`; category translations are `P→T` and are protected through the category parent.
