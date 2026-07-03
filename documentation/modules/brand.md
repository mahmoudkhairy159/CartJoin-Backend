# Brand Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Brand`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P1 — catalog phase (build alongside Category)

> **Status: Implemented.** Full CRUD, translations, media, dropdown, export,
> and toggle-active are built and live across the Admin, Tenant, Vendor
> (read-only), and User (read-only) surfaces.

## Responsibility

Manages tenant-scoped product brand records with multilingual translations,
logo media, website URL, and storefront visibility controls. Brands are used
for catalog filtering, storefront discovery, and product organisation.

## Architecture

Follows the `BaseModule` layering used across the codebase:

```
Controller
  └── BrandServiceInterface (DI-bound in BrandServiceProvider)
        └── BrandService (extends BaseService)
              └── BrandRepository (extends CustomBaseRepository)
                    └── Model (Filterable + Translatable + TracksUserActionsTrait)
```

### Key Classes

| Layer | Class |
|---|---|
| Interface | `BrandServiceInterface` (extends `BaseServiceInterface`; adds `toggleIsActive`) |
| Service | `BrandService` (extends `BaseService`) |
| Repository | `BrandRepository` (extends `CustomBaseRepository`; `fileFields(): ['image' => 'image']`) |
| Model | `Brand` (Translatable + Filterable + TracksUserActionsTrait + UploadFileTrait), `BrandTranslation` (Sluggable) |
| Filter | `BrandFilter` (EloquentFilter) |
| Export | `BrandsExport` (extends `BaseExportFile`) |
| Form Requests | `Admin\Brand\{Store,Update}BrandRequest`, `Tenant\Brand\{Store,Update}BrandRequest` |

### Controllers

- **Admin** (`Admin\BrandController`) extends `BaseController` and uses `handleIndex` / `handleShow` / `handleStore` / `handleUpdate` / `handleDestroy`. Admin is global; the request must supply a validated `tenant_id` on create. Additional actions: `listDropdown`, `toggleIsActive`, `exportBrands`.
- **Tenant** (`Tenant\BrandController`) extends `BaseController`, force-scope every query to the auth tenant's `tenant_id` via `indexFilters()` + `requireTenantOwnership()`. Cross-tenant access returns **404, never 403** (Constitution Principle I). `tenant_id` is stripped from the body and stamped from auth on create.
- **Vendor** (`Vendor\BrandController`) extends plain `Controller` + `ApiResponseTrait`; read-only `index`/`show` scoped to the vendor's resolved `tenant_id` and active records only.
- **User** (`User\BrandController`) extends plain `Controller` + `ApiResponseTrait`; read-only storefront `index`/`show` scoped to the customer's `tenant_id`, active records only, ordered by `sort_order`.

## ACL Permission Keys (`config/acl.php`)

```
brands.show
brands.create
brands.update
brands.destroy
brands.export
```

### Tenant ACL (`config/tenant_acl.php`)

```
brands.show
brands.create
brands.update
brands.destroy
```

### Vendor ACL (`config/vendor_acl.php`, merged into global `vendor-acl`)

```
brands.show
```

The vendor surface is read-only (`index`/`show` only), so only `brands.show` is
exposed — there is no create/update/destroy/export permission for vendors.

## API Endpoints

### Admin (`admin-api` guard, auth + `permission:` middleware)

```
GET    /api/admin/v1/brands                          index    (filters: search, isActive, tenantId, websiteUrl, dateRange)
GET    /api/admin/v1/brands/list-dropdown            listDropdown
GET    /api/admin/v1/brands/export                   export   (Excel download)
POST   /api/admin/v1/brands                          store    { {locale}.name, {locale}.description?, tenant_id, website_url?, image?, sort_order?, is_active }
GET    /api/admin/v1/brands/{id}                     show
PUT    /api/admin/v1/brands/{id}                     update   { {locale}.name, {locale}.description?, website_url?, image?, sort_order?, is_active }
PATCH  /api/admin/v1/brands/{id}/toggle-is-active    toggleIsActive
DELETE /api/admin/v1/brands/{id}                     destroy
```

### Tenant (`tenant-api` guard, auth + `tenantPermission:` middleware, tenant-scoped)

```
GET    /api/tenant/v1/brands                         index    (filters: search, isActive, websiteUrl, dateRange — tenant-forced)
GET    /api/tenant/v1/brands/{id}                    show
POST   /api/tenant/v1/brands                         store    { {locale}.name, {locale}.description?, website_url?, image?, sort_order?, is_active }
PUT    /api/tenant/v1/brands/{id}                    update   { {locale}.name, {locale}.description?, website_url?, image?, sort_order?, is_active }
PATCH  /api/tenant/v1/brands/{id}/toggle-is-active   toggleIsActive
DELETE /api/tenant/v1/brands/{id}                    destroy
```

### Vendor (`vendor-api` guard, auth, read-only)

```
GET    /api/vendor/v1/brands                         index    (active only, scoped to vendor's tenant_id, ordered by sort_order asc)
GET    /api/vendor/v1/brands/{id}                    show
```

### User (`user-api` guard, auth required, storefront read-only)

```
GET    /api/user/v1/brands                           index    (active only, scoped to customer's tenant_id, ordered by sort_order asc)
GET    /api/user/v1/brands/{id}                      show
```

## Business Rules

- `tenant_id` is never trusted from the request body on scoped guards (tenant/user/vendor); it is stripped and stamped from `Auth::guard(...)->user()->tenant_id` in the service. Admin is the only surface that accepts a validated `tenant_id` (it is global, unscoped).
- Cross-tenant single-record access (show/update/destroy/toggle) returns **404, never 403** via `requireTenantOwnership()` — existence is not enumerable.
- List queries are always scoped: Tenant controller force-merges `tenantId` server-side into `indexFilters()`. Vendor/User surfaces additionally force `isActive = 1`.
- `is_active` is an unsigned tinyInteger (`0` = inactive, `1` = active; default `1`). `toggleIsActive` flips the value.
- Translations follow `astrotomic/laravel-translatable`. `{locale}.name` is required per supported locale (e.g. `en`, `ar`); `{locale}.description` is optional. Brand slugs are auto-generated by `cviebrock/eloquent-sluggable` on the translation model (source `['name','id']`) — the client never supplies `slug`.
- The brand logo is uploaded as a multipart `image` file. `BrandRepository::fileFields()` maps `['image' => 'image']`, the file is stored under the `brands` directory, and the stored path is exposed as `image_url` (resolved via `UploadFileTrait::getFileUrl()`). On update, a new upload replaces the previous file.
- `created_by` / `updated_by` are polymorphic (`nullableMorphs`) populated by `Modules\Core\App\Traits\TracksUserActionsTrait` from the authenticated user on create/update.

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
| `locale` | varchar(10) | indexed |
| `name` | varchar | — |
| `slug` | varchar | — |
| `description` | text | nullable |

Unique: `(brand_id, locale)`. Indexes: `INDEX(brand_id)`

## Relationships

- `Brand` belongs to `Tenant`
- `Brand` has many `BrandTranslation`
- `Brand` morphTo `createdBy` / `updatedBy` (via `TracksUserActionsTrait`)
- `Brand` has many `Product` (defined in the Product module)

## Dependencies

`BaseModule`, `Core`, `Tenant`
