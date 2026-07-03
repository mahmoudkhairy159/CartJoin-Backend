# FAQs Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Faqs`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P2 — promotions & content phase

> **Status: Implemented.** Full CRUD for both FAQs and FAQ categories,
> translations, reorder, dropdown, export, and toggle-active are built and
> live across the Admin, Tenant, Vendor (read-only), and User (read-only)
> surfaces — shipped ahead of its originally-planned Phase 2 slot.

## Responsibility

Manages tenant-scoped help content: FAQ categories and individual FAQ items
with multilingual translations, publishing controls, and display ordering.
FAQs are surfaced on the storefront to help Users without requiring
support contact.

## Architecture

Follows the `BaseModule` layering used across the codebase:

```
Controller
  └── FaqServiceInterface / FaqCategoryServiceInterface (DI-bound in FaqsServiceProvider)
        └── FaqService / FaqCategoryService (extends BaseService)
              └── FaqRepository / FaqCategoryRepository (extends CustomBaseRepository)
                    └── Model (Filterable + Translatable)
```

### Key Classes

| Layer | Class |
|---|---|
| Interface | `FaqServiceInterface` (extends `BaseServiceInterface`; adds `toggleIsActive`, `reorder`), `FaqCategoryServiceInterface` (adds `toggleIsActive`) |
| Service | `FaqService`, `FaqCategoryService` (extend `BaseService`) |
| Repository | `FaqRepository`, `FaqCategoryRepository` (extend `CustomBaseRepository`; `fileFields(): []`) |
| Model | `Faq`, `FaqCategory` (Translatable + Filterable), `FaqTranslation`, `FaqCategoryTranslation` |
| Filter | `FaqFilter`, `FaqCategoryFilter` (EloquentFilter) |
| Export | `FaqsExport`, `FaqCategoriesExport` (extend `BaseExportFile`) |
| Form Requests | `Admin\Faq\{Store,Update}FaqRequest`, `Admin\FaqCategory\{Store,Update}FaqCategoryRequest`, `Tenant\Faq\{Store,Update,Reorder}FaqRequest`, `Tenant\FaqCategory\{Store,Update}FaqCategoryRequest` |

### Controllers

- **Admin** (`Admin\FaqController`, `Admin\FaqCategoryController`) extend `BaseController` and use `handleIndex` / `handleShow` / `handleStore` / `handleUpdate` / `handleDestroy`. Admin is global; the request must supply a validated `tenant_id` on create. Additional actions: `listDropdown` (categories), `toggleIsActive`, `exportFaqs` / `exportFaqCategories`, `reorder`.
- **Tenant** (`Tenant\FaqController`, `Tenant\FaqCategoryController`) extend `BaseController`, force-scope every query to the auth tenant's `tenant_id` via `indexFilters()` + `requireTenantOwnership()`. Cross-tenant access returns **404, never 403** (Constitution Principle I). `tenant_id` is stripped from the body and stamped from auth on create.
- **Vendor** (`Vendor\FaqController`, `Vendor\FaqCategoryController`) extend plain `Controller` + `ApiResponseTrait`; read-only `index`/`show` scoped to the vendor's resolved `tenant_id` and active records only.
- **User** (`User\FaqController`, `User\FaqCategoryController`) extend plain `Controller` + `ApiResponseTrait`; read-only storefront `index`/`show` scoped to the customer's `tenant_id`, active records only, ordered by `sort_order`.

## ACL Permission Keys (`config/acl.php`)

```
faqs.show
faqs.create
faqs.update
faqs.destroy
faqs.export
faq-categories.show
faq-categories.create
faq-categories.update
faq-categories.destroy
faq-categories.export
```

### Tenant ACL (`config/tenant_acl.php`)

```
faqs.show
faqs.create
faqs.update
faqs.destroy
faq-categories.show
faq-categories.create
faq-categories.update
faq-categories.destroy
```

## API Endpoints

### Admin (`admin-api` guard, auth + `permission:` middleware)

```
GET    /api/admin/v1/faqs                          index    (filters: search, isActive, tenantId, faqCategoryId, dateRange)
GET    /api/admin/v1/faqs/export                   export   (Excel download)
PUT    /api/admin/v1/faqs/reorder                  reorder  { ids: [int] }
POST   /api/admin/v1/faqs                          store    { {locale}.question, {locale}.answer, tenant_id, faq_category_id?, sort_order?, is_active }
GET    /api/admin/v1/faqs/{id}                     show
PUT    /api/admin/v1/faqs/{id}                     update   { {locale}.question, {locale}.answer, faq_category_id?, sort_order?, is_active }
PATCH  /api/admin/v1/faqs/{id}/toggle-is-active    toggleIsActive
DELETE /api/admin/v1/faqs/{id}                     destroy

GET    /api/admin/v1/faq-categories                index    (filters: search, isActive, tenantId, dateRange)
GET    /api/admin/v1/faq-categories/list-dropdown  listDropdown
GET    /api/admin/v1/faq-categories/export         export   (Excel download)
POST   /api/admin/v1/faq-categories                store    { {locale}.name, tenant_id, sort_order?, is_active }
GET    /api/admin/v1/faq-categories/{id}           show
PUT    /api/admin/v1/faq-categories/{id}           update   { {locale}.name, sort_order?, is_active }
PATCH  /api/admin/v1/faq-categories/{id}/toggle-is-active  toggleIsActive
DELETE /api/admin/v1/faq-categories/{id}           destroy
```

### Tenant (`tenant-api` guard, auth + `tenantPermission:` middleware, tenant-scoped)

```
GET    /api/tenant/v1/faqs                         index    (filters: search, isActive, faqCategoryId, dateRange — tenant-forced)
PUT    /api/tenant/v1/faqs/reorder                 reorder  { ids: [int] }   (all ids must belong to tenant)
GET    /api/tenant/v1/faqs/{id}                    show
POST   /api/tenant/v1/faqs                         store    { {locale}.question, {locale}.answer, faq_category_id?, sort_order?, is_active }
PUT    /api/tenant/v1/faqs/{id}                    update   { {locale}.question, {locale}.answer, faq_category_id?, sort_order?, is_active }
PATCH  /api/tenant/v1/faqs/{id}/toggle-is-active   toggleIsActive
DELETE /api/tenant/v1/faqs/{id}                    destroy

GET    /api/tenant/v1/faq-categories               index    (filters: search, isActive, dateRange — tenant-forced)
GET    /api/tenant/v1/faq-categories/{id}          show
POST   /api/tenant/v1/faq-categories               store    { {locale}.name, sort_order?, is_active }
PUT    /api/tenant/v1/faq-categories/{id}          update   { {locale}.name, sort_order?, is_active }
PATCH  /api/tenant/v1/faq-categories/{id}/toggle-is-active  toggleIsActive
DELETE /api/tenant/v1/faq-categories/{id}          destroy
```

### Vendor (`vendor-api` guard, auth, read-only)

```
GET    /api/vendor/v1/faqs                         index    (active only, scoped to vendor's tenant_id)
GET    /api/vendor/v1/faqs/{id}                    show
GET    /api/vendor/v1/faq-categories               index
GET    /api/vendor/v1/faq-categories/{id}          show
```

### User (`user-api` guard, auth required, storefront read-only)

```
GET    /api/user/v1/faqs                           index    (active only, ordered by sort_order asc)
GET    /api/user/v1/faqs/{id}                      show
GET    /api/user/v1/faq-categories                 index
GET    /api/user/v1/faq-categories/{id}            show
```

## Business Rules

- `tenant_id` is never trusted from the request body on scoped guards (tenant/user/vendor); it is stripped and stamped from `Auth::guard(...)->user()->tenant_id` in the service. Admin is the only surface that accepts a validated `tenant_id` (it is global, unscoped).
- Cross-tenant single-record access (show/update/destroy/toggle) returns **404, never 403** via `requireTenantOwnership()` — existence is not enumerable.
- List queries are always scoped: Tenant/Vendor/User controllers force-merge `tenantId` server-side into `indexFilters()`. Vendor/User surfaces additionally force `isActive = 1`.
- `is_active` is an unsigned tinyInteger (`0` = inactive, `1` = active; default `1`). `toggleIsActive` flips the value.
- `reorder` accepts an ordered `ids` array and rewrites `sort_order` by array index position. On the tenant surface, all IDs must belong to the authenticated tenant (otherwise 404).
- Translations follow `astrotomic/laravel-translatable`. `{locale}.question` / `{locale}.answer` (FAQ) and `{locale}.name` (FAQ Category) are required per supported locale (e.g. `en`, `ar`). FAQ category slugs are auto-generated by `cviebrock/eloquent-sluggable` on the translation model.

## Database Tables

### `faq_categories`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `sort_order` | integer | default `0` |
| `is_active` | tinyint unsigned | default `1` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id)`

---

### `faq_category_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `faq_category_id` | bigint unsigned | FK → faq_categories, cascade |
| `locale` | varchar(10) | indexed |
| `name` | varchar | — |
| `slug` | varchar | indexed |

Unique: `(faq_category_id, locale, slug)`

---

### `faqs`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `faq_category_id` | bigint unsigned | nullable; FK → faq_categories, set null |
| `sort_order` | integer | default `0` |
| `is_active` | tinyint unsigned | default `1` |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, faq_category_id, is_active)`

---

### `faq_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `faq_id` | bigint unsigned | FK → faqs, cascade |
| `locale` | varchar(10) | indexed |
| `question` | text | — |
| `answer` | longtext | — |

Unique: `(faq_id, locale)`

## Dependencies

`BaseModule`, `Core`, `Tenant`
