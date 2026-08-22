# Admin Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Active — code-verified 2026-07-03 (routes, ACL keys, models); **compliance audit `025-admin-audit` implemented & merged 2026-07-27** (commit `c9a4c94`) — closed all 7 requirements (401/403 envelope agreement, `imports` queue, `Str::password()` import fallback, baseline feature-test suite, `strict_types` everywhere, `$this->route('id')`, super-admin delete guard relocated into `RoleService`).

**Namespace**: `Modules\Admin`
**Guard**: `auth:admin-api`
**Route file**: `admin-api.php` → prefix `/api/admin/v1/`
**Status**: ✅ Implemented & Reviewed

> **Note on layering:** The Admin module is the reference implementation of the
> reusable base classes in [`Modules/BaseModule`](./base-module.md). Every
> controller/service/repository/interface here extends the corresponding
> `Base*` class and overrides only what is admin-specific. See
> [Base Module](./base-module.md) for the contract those base classes define.

## Responsibility

Manages the **platform operator layer**: admin user management, role &
permission management (custom RBAC, not spatie), admin authentication support,
permission introspection, and admin import/export. Authentication itself lives
in `Modules/Auth` — the Admin module owns the `Admin`, `Role`, `RoleTranslation`,
and `AdminOTP` models and the business rules around them.

## Models

| Model | Table | Audit Strategy | Key Traits |
|---|---|---|---|
| `Admin` | `admins` | polymorphic `created_by` / `updated_by` | `Filterable`, `HasFactory`, `Notifiable`, `UploadFileTrait`, `TracksUserActionsTrait`, `JWTSubject` |
| `Role` | `roles` | polymorphic `created_by` / `updated_by` | `Filterable`, `HasFactory`, `Translatable` (astrotomic), `TracksUserActionsTrait` |
| `RoleTranslation` | `role_translations` | — | (translation pivot) |
| `AdminOTP` | `admin_o_t_ps` | — | — |

### Audit columns — polymorphic, not plain bigints

Both `admins` and `roles` use **polymorphic** audit morphs (via the shared
`Modules\Core\App\Traits\TracksUserActionsTrait`):

```php
$table->nullableMorphs('created_by');   // created_by_id + created_by_type
$table->nullableMorphs('updated_by');   // updated_by_id + updated_by_type
```

This lets a record be created/updated by an `Admin`, a future `TenantAdmin`,
or any other morph — the actor class is stored alongside the id.

### `Admin` model highlights

- Extends `Illuminate\Foundation\Auth\User` (i.e. an `Authenticatable`) and
  implements `JWTSubject` (`PHPOpenSourceSaver\JWTAuth`) so it is directly
  usable by the `admin-api` guard.
- `password` is auto-hashed via `setPasswordAttribute`.
- Appended accessor: `image_url` (resolves stored `image` path to a full URL
  via `UploadFileTrait::getFileUrl()`).
- `role()` → `belongsTo(Role)`; `permissions()` flattens the role's permission
  array; `hasPermission($key)` enforces the `all` vs `custom` permission logic.
- `otps()` → `hasMany(AdminOTP)`; `fcmTokens()` → `hasMany(AdminFcmToken)`
  (defined in `Modules\Notification`); `routeNotificationForFcm()` returns the
  token array for FCM notifications.

### `Role` model highlights

- `Translatable` (`astrotomic/laravel-translatable`); translated attributes are
  `name` and `description`.
- Two permission-type constants: `PERMISSION_TYPE_ALL = 'all'` and
  `PERMISSION_TYPE_CUSTOM = 'custom'`.
- `permissions` cast as `array` (JSON column).
- `admins()` → `hasMany(Admin)`.

## Database Tables

### `admins`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `name` | varchar | — |
| `username` | varchar | unique; indexed; auto-generated if absent (see Observer) |
| `email` | varchar | unique; nullable; indexed |
| `phone` | varchar | unique; nullable |
| `birth_date` | date | nullable |
| `password` | varchar | nullable; auto-hashed on set |
| `image` | varchar | nullable; relative storage path |
| `is_active` | tinyint unsigned | default `1`; indexed |
| `blocked` | tinyint unsigned | default `0` |
| `login_attempts` | integer unsigned | default `0` |
| `last_failed_login_at` | timestamp | nullable |
| `last_login_at` | timestamp | nullable |
| `role_id` | bigint unsigned | indexed; soft ref (no FK) |
| `created_by_id` | bigint unsigned | nullable; part of `created_by` morph |
| `created_by_type` | string | nullable; part of `created_by` morph |
| `updated_by_id` | bigint unsigned | nullable; part of `updated_by` morph |
| `updated_by_type` | string | nullable; part of `updated_by` morph |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `email`, `username`, `is_active`, `role_id`,
`(created_by_id, created_by_type)`, `(updated_by_id, updated_by_type)`.

---

### `roles`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `permission_type` | varchar | `'all'` or `'custom'`; nullable; indexed |
| `permissions` | json | nullable; array of permission keys |
| `created_by_id` / `created_by_type` | morph | nullable |
| `updated_by_id` / `updated_by_type` | morph | nullable |
| `created_at` / `updated_at` | timestamp | — |

---

### `role_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `role_id` | bigint unsigned | FK → roles, cascade |
| `locale` | varchar | indexed |
| `name` | varchar | unique per `(name, locale)` (enforced in `StoreRoleRequest`) |
| `description` | text | nullable |

Unique on `(role_id, locale)` (astrotomic convention).

---

### `admin_o_t_ps`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `otp` | varchar | — |
| `admin_id` | bigint unsigned | FK → admins, cascade |
| `expires_at` | timestamp | — |
| `created_at` / `updated_at` | timestamp | — |

---

## Layering & Base-Class Inheritance

Every layer extends the corresponding `BaseModule` base class. This is the
pattern all future commerce modules should copy.

```
RoleController    extends BaseController        (Modules\BaseModule\App\Http\Controllers)
RoleService       extends BaseService           (Modules\BaseModule\App\Services)
RoleServiceInterface extends BaseServiceInterface (Modules\BaseModule\App\Contracts)
RoleRepository    extends CustomBaseRepository  (Modules\BaseModule\App\Repositories)
AdminRepository   extends CustomBaseRepository
AdminController   extends BaseController
AdminService      extends BaseService
AdminServiceInterface extends BaseServiceInterface
```

What each layer inherits (full reference in [Base Module](./base-module.md)):

| Inherits from | Admin/Role override |
|---|---|
| `BaseService::getAll/createOne/findOneById/updateOne/deleteOne/export/import/validateImport` | `AdminService` overrides `export/import/validateImport` (Excel job pipeline, dispatched onto the `imports` queue); `RoleService` overrides `createOne/updateOne` for permission normalization and `deleteOne` to enforce super-admin delete protection (`Role::SUPER_ADMIN_ID`), and throws `BadMethodCallException` for unsupported `export/import`. Audit-column actor resolution is handled by the `TracksUserActionsTrait` model hook, not in the Service. |
| `BaseController::handleIndex/handleShow/handleStore/handleUpdate/handleDestroy/handleExport` | Controllers implement `getService()`, `resourceClass()`, `collectionClass()`, and the `*With()`, `*Message()` hooks; thin action methods just delegate. |
| `CustomBaseRepository::getAll/getOneById/createOne/updateOne/deleteOne` | `AdminRepository` re-implements `createOne/updateOne/deleteOne` to handle the `image` upload + password/blocking logic. `RoleRepository` uses the base implementations directly. |
| `BaseFormRequest::authorize/failedValidation` | All `Store*Request`/`Update*Request` extend it for the unified 422 JSON envelope. |

## Services & Contracts

| Interface | Implementation | Notes |
|---|---|---|
| `AdminServiceInterface` | `AdminService` | `extends BaseServiceInterface`; adds `findByEmail`, `block`, `toggleIsActive`, typed `import`/`validateImport` |
| `RoleServiceInterface` | `RoleService` | `extends BaseServiceInterface`; adds `getAllWithoutPagination`; overrides `createOne/updateOne` for permission normalization and `deleteOne` to enforce super-admin delete protection (`Role::SUPER_ADMIN_ID`) |
| `PermissionServiceInterface` | `PermissionService` | thin wrapper over `PermissionRepository` |

> **Authentication services are NOT here.** Admin login/logout/me/OTP live in
> `Modules\Auth\App\Services\Admin\AuthService` (see
> [Auth Module](./auth.md)). `AdminService` is purely CRUD + import/export.

### Service bindings (registered in `AdminServiceProvider::register()`)

```php
$this->app->bind(AdminServiceInterface::class, AdminService::class);
$this->app->bind(RoleServiceInterface::class, RoleService::class);
$this->app->bind(PermissionServiceInterface::class, PermissionService::class);
```

### Actor resolution for audit columns

Audit columns (`created_by_*` / `updated_by_*` polymorphs) are populated by
`Modules\Core\App\Traits\TracksUserActionsTrait` model-boot hooks
(`creating`/`updating`) on both `Admin` and `Role`, which read
`Auth::guard('admin-api')->user()` at persist time. There is **no**
`RoleService::actingAdminId()` method — Services do not need to pass an actor
id at all; the trait handles it transparently so CRUD signatures stay
compatible with `BaseServiceInterface`.

## Repositories

| Repository | Model | Custom methods beyond base |
|---|---|---|
| `AdminRepository` | `Admin` | `findByEmail`, `findByIdentity` (email **or** username), `block`, `updatePassword`, `deactivateAdmin`, `setFcmToken`, `getFcmToken`, `getAdminsCountForExport`; overrides `createOne/updateOne/deleteOne` for `image` + password/blocking handling |
| `RoleRepository` | `Role` | none — uses base `CustomBaseRepository` CRUD as-is |
| `PermissionRepository` | (no model) | `getAllPermissions()` → delegates to `core()->getACL()` |
| `AdminOtpRepository` | `AdminOTP` | OTP lifecycle (used by `Modules\Auth`) |

All Eloquent filters are applied through eloquentfilter:

- `AdminsFilter` — `search` (name/username/phone/email + role name), `roleId`,
  `roleName`, `isActive`, `blocked`.
- `RolesFilter` — `search` via `whereTranslationLike('name', ...)`.

List sorting is separate from filters. `BaseController::handleIndex` reads
`sortBy` / `sortDirection` (aliases `sort_by` / `sort_direction`) and forwards
them to `getAll` after allowlisting:

- **Admins** — `id`, `name`, `username`, `email`, `phone`, `is_active`,
  `blocked`, `role_id`, `last_login_at`, `created_at`, `updated_at`.
- **Roles** — `id`, `name` (current-locale translation), `permission_type`,
  `admins_count`, `created_at`, `updated_at`.

Default order is `created_at desc` (plus `id` as a stable tie-breaker). Unknown
columns and invalid directions are ignored rather than 422.

## Form Requests

All extend `Modules\BaseModule\App\Http\Requests\BaseFormRequest` (unified 422
JSON envelope with `errors` / `message` / `statusCode`).

| Request | Key rules |
|---|---|
| `StoreAdminRequest` | `name` req string 6–256; `username` nullable unique; `email` req unique; `phone` req regex `^\+\d{10,15}$` unique; `is_active`/`blocked` req `in:1,0`; `role_id` req `exists:roles,id`; `password` req strong regex + `confirmed`; `image` nullable image ≤5000KB |
| `UpdateAdminRequest` | relaxed variants of the above for updates |
| `ImportAdminsRequest` | file + `chunkSize` + `override` flag accessors |
| `StoreRoleRequest` | per-locale `{$locale}.name` req unique on `role_translations`; `permission_type` req `in:all,custom`; `permissions` array `required_if:permission_type,custom` |
| `UpdateRoleRequest` | per-locale update rules |

## Resources (`App/resources/`)

| Resource | Purpose |
|---|---|
| `Admin\AdminResource` | full admin payload incl. `role` (as `BaseRoleResource`), flattened `permissions`, conditional `created_by`/`updated_by` (when loaded) |
| `Admin\AdminCollection` | paginated admin list |
| `Admin\BaseAdminResource` | minimal admin shape |
| `Admin\AdminDropdownResource` + `AdminDropdownCollection` | dropdown payload (`id`, `name`, `image`) |
| `Role\RoleResource` | full role payload |
| `Role\RoleCollection` | paginated role list |
| `Role\BaseRoleResource` | minimal role shape (nested inside `AdminResource`) |
| `Role\RoleDropdownResource` + `RoleDropdownCollection` | role dropdown payload |

## Observer

`AdminObserver` is registered in `AdminServiceProvider::boot()` via
`Admin::observe(AdminObserver::class)`.

- `creating` — auto-generates a unique `username` from `name` when none is
  supplied (cleaned, lowercased, `_`-joined, min length 6, suffixed on
  collisions up to the 256-char column limit).

## Import / Export

Admins support bulk Excel/CSV import and export (roles do **not**).

```
Export:  GET…/admins/export  → AdminService::export() → AdminsExport (FromQuery, chunked) → direct .xlsx download
Import:  POST /admins/import  → validate file → upload to local disk → dispatch ImportAdminsJob (queue) → returns job_id
Dry-run: POST /admins/import/validate → AdminsImportPreview → returns stats, deletes temp file
```

- `AdminsExport` extends `BaseExportFile` (`FromQuery`, `WithChunkReading`,
  `WithHeadings`, `WithMapping`, `WithStyles`).
- `AdminsImport` implements `ShouldQueue`, `ToCollection`, `WithBatchInserts`,
  `WithChunkReading`, `WithHeadingRow`; uses `ProcessesAdminImportRows` trait.
- `AdminsImportPreview` is the dry-run twin (`isDryRun() === true`).
- `ImportAdminsJob` (`ShouldQueue`): timeout 900s, 2 tries, backoff
  `[30, 60, 120]`, `retryUntil` +30 min, cleans up the temp file in `failed()`.
- Service-level guards: extension whitelist (`xlsx/xls/csv`), 10 MB max,
  empty-set short-circuit returning `estimated_count: 0`.

## Active API Endpoints

> Auth endpoints (`login`, `logout`, `me`, OTP) are registered by `Modules\Auth`
> on the same `/api/admin/...` surface — see [Auth Module](./auth.md).

```
# Permissions
GET   /api/admin/v1/permissions

# Roles
GET   /api/admin/v1/roles              ?search=&per_page=&sortBy=&sortDirection=
GET   /api/admin/v1/roles/list-dropdown
GET   /api/admin/v1/roles/list
GET   /api/admin/v1/roles/{id}
POST  /api/admin/v1/roles
PUT   /api/admin/v1/roles/{id}
DELETE /api/admin/v1/roles/{id}        # super-admin role (Role::SUPER_ADMIN_ID = 1) is protected — enforced by RoleService::deleteOne()

# Admins
GET   /api/admin/v1/admins             ?search=&isActive=&roleId=&blocked=&per_page=&sortBy=&sortDirection=
GET   /api/admin/v1/admins/list-dropdown
GET   /api/admin/v1/admins/{id}
POST  /api/admin/v1/admins
PUT   /api/admin/v1/admins/{id}
DELETE /api/admin/v1/admins/{id}
POST  /api/admin/v1/admins/{id}/deactivate
POST  /api/admin/v1/admins/export
POST  /api/admin/v1/admins/import
POST  /api/admin/v1/admins/import/validate
```

Route names are namespaced under `admin-api.` (e.g. `admin-api.admins.index`,
`admin-api.roles.store`).

## ACL Permission Keys (`config/acl.php`)

```php
roles.show / create / update / destroy
admins.show / create / update / destroy / export / import
```

The `acl.php` config is merged into the global `acl` key by
`AdminServiceProvider::registerConfig()` and surfaced through
`core()->getACL()` (used by `PermissionRepository::getAllPermissions()`).
Permission enforcement is done via the `permission:{key}` middleware on
controller constructors (see `CheckPermission` middleware) — this is a custom
RBAC driven by the `Role.permission_type` + `permissions` JSON, **not** spatie.

## Directory Layout

```
Modules/Admin/
├─ App/
│  ├─ Contracts/         AdminServiceInterface, RoleServiceInterface, PermissionServiceInterface
│  ├─ Http/
│  │  ├─ Controllers/    AdminController, RoleController, PermissionsController
│  │  ├─ Middleware/     CheckPermission
│  │  ├─ Requests/       Admin/*, Role/*
│  │  └─ resources/      Admin/*, Role/*   (JsonResource + Collections)
│  ├─ Services/          AdminService, RoleService, PermissionService
│  ├─ Repositories/      AdminRepository, RoleRepository, PermissionRepository, AdminOtpRepository
│  ├─ Models/            Admin, Role, RoleTranslation, AdminOTP
│  ├─ Filters/           AdminsFilter, RolesFilter      (eloquentfilter)
│  ├─ Observers/         AdminObserver
│  ├─ Exports/           AdminsExport
│  ├─ Imports/           AdminsImport, AdminsImportPreview, Concerns/ProcessesAdminImportRows
│  ├─ Jobs/              ImportAdminsJob
│  └─ Providers/         AdminServiceProvider, RouteServiceProvider, EventServiceProvider
├─ Database/
│  ├─ migrations/        admins, roles, role_translations, admin_o_t_ps
│  └─ Seeders/           RoleSeeder, AdminSeeder, AdminDatabaseSeeder
├─ config/               config.php, acl.php
├─ lang/                 en/app.php, ar/app.php
└─ routes/               admin-api.php (+ vendor-api.php, tenant-api.php, user-api.php, web.php)
```

## Seeders

- `RoleSeeder` — seeds the default roles (including the protected super-admin
  role, `id = 1`) and their permission types.
- `AdminSeeder` — seeds the initial platform admin account(s).

## Dependencies

`Core` (helpers like `core()->getACL()`, `TracksUserActionsTrait`),
`BaseModule` (all `Base*` classes + `BaseFormRequest` + `BaseExportFile`),
`Auth` (owns the admin auth flow), `Notification` (`AdminFcmToken` model +
FCM routing).

## Commerce Extension Points

Every new commerce module adds its admin-side permission keys to its own
`config/acl.php`; `AdminServiceProvider` (and equivalents) merge them into the
global `acl` config so they appear in `GET /permissions` and become assignable
to roles. Platform admin commerce responsibilities (planned):

- Cross-tenant product and vendor moderation
- Tenant suspension and reactivation
- Platform-wide revenue, payment health, and user growth reports
- Global configuration and area data management
