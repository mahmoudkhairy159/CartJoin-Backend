# Core Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Core`
**Route files**: all route files (provides shared utilities)

## Responsibility

Provides shared platform services consumed by all other modules. Core does
not depend on any other module — it is the base infrastructure layer.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `CoreConfig` | `core_configs` | `key`, `value`, `type`, `display_name`, `section` |
| `Tag` | `tags` | `name`, `is_active`, `created_by`, `updated_by` |
| `Color` | `colors` | `code` |
| `ColorTranslation` | `color_translations` | `color_id`, `locale`, `title` |
| `WorkingHour` | `working_hours` | `workable_id`, `workable_type`, `day`, `is_open` |
| `WorkingHourSlot` | `working_hour_slots` | `working_hour_id`, `start_time`, `end_time` |

> `contact_messages` and `support_tickets` were extracted into the dedicated `ContactMessage` and `SupportTicket` modules (built on `BaseModule`). Their models, controllers, services, repositories, routes, config, and seeders no longer live in Core. `upload_sessions`, `import_jobs`, `import_row_errors`, and `export_jobs` live in Core migrations but are documented under the `media-upload` / `import-export` module docs.

## Shared Traits & Services

| Artifact | Path | Purpose |
|---|---|---|
| `ApiResponseTrait` | `app/Traits/ApiResponseTrait` | Consistent JSON envelope for all responses |
| `UploadFileTrait` | `app/Traits/UploadFileTrait` | File upload, URL generation, deletion |
| `HasActiveScope` | `app/Traits/HasActiveScope` | `scopeActive()` on models with `is_active` |
| `TracksUserActionsTrait` | `Modules/Core/App/Traits/` | Auto-fills `created_by_id/type`, `updated_by_id/type` |
| `ImportPreviewService` | `app/Support/ImportPreviewService` | Validates CSV headers and previews first rows |
| `BelongsToTenant` *(package)* | `Stancl\Tenancy\Database\Concerns\BelongsToTenant` | Auto-scopes primary models to the active tenant; provided by `stancl/tenancy` |
| `BelongsToPrimaryModel` *(package)* | `Stancl\Tenancy\Database\Concerns\BelongsToPrimaryModel` | Auto-scopes secondary models through their parent; provided by `stancl/tenancy` |

## Database Tables

### `core_configs`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `type` | varchar | nullable |
| `display_name` | varchar | nullable |
| `key` | varchar | unique; nullable |
| `value` | text | nullable |
| `section` | varchar | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `tags`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `name` | varchar | — |
| `is_active` | tinyint | default `1` |
| `updated_by` | bigint unsigned | nullable; FK → admins, set null |
| `created_by` | bigint unsigned | nullable; FK → admins, set null |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `colors`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `code` | varchar | nullable |

---

### `color_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `color_id` | bigint unsigned | FK → colors, cascade |
| `locale` | varchar | index |
| `title` | varchar | — |

Unique: `(color_id, locale)`

---

### `working_hours`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `workable_id` | bigint unsigned | (morphs) |
| `workable_type` | varchar | (morphs) |
| `day` | tinyint | — |
| `is_open` | tinyint unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(workable_type, workable_id, day)`

---

### `working_hour_slots`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `working_hour_id` | bigint unsigned | FK → working_hours |
| `start_time` | time | — |
| `end_time` | time | — |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

## Commerce Usage

- **Uploads**: `UploadFileTrait` used by Product, Brand, Category, Banner, Vendor, User, Tenant models for image management
- **Configs**: `CoreConfig` stores storefront settings like maintenance mode, platform name, default locale
- **Tags**: polymorphic — attach to Products, Blogs, or any future model
- **Colors**: used by product attribute values (color swatches) and UI configuration
- **Working hours**: polymorphic — used by tenant branches and inventory locations

## Dependencies

None — Core is the base infrastructure module.
