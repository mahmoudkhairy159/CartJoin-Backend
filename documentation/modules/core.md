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
| `CoreConfig` | `core_configs` | `key`, `value`, `type`, `group` |
| `Tag` | `tags` | `name`, `type`, `color` |
| `Color` | `colors` | `hex_code` |
| `ColorTranslation` | `color_translations` | `color_id`, `locale`, `name` |
| `ContactMessage` | `contact_messages` | `tenant_id`, `user_id`, `name`, `email`, `subject`, `message`, `status` |
| `SupportTicket` | `support_tickets` | `creator_id`, `creator_type`, `subject`, `status` |
| `WorkingHour` | `working_hours` | `workable_id`, `workable_type`, `day_of_week` |
| `WorkingHourSlot` | `working_hour_slots` | `working_hour_id`, `open_time`, `close_time` |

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

## Commerce Usage

- **Uploads**: `UploadFileTrait` used by Product, Brand, Category, Banner, Vendor, User, Tenant models for image management
- **Configs**: `CoreConfig` stores storefront settings like maintenance mode, platform name, default locale
- **Tags**: polymorphic — attach to Products, Blogs, or any future model
- **Colors**: used by product attribute values (color swatches) and UI configuration
- **Working hours**: polymorphic — used by tenant branches and inventory locations
- **ContactMessage**: initial capture; extended with assignment and reply workflow in the ContactMessage commerce module
- **SupportTicket**: used by users and admins for platform support

## ContactMessage Commerce Extension

When the ContactMessage module is built, it will extend Core's `contact_messages`
table by adding:
- `contact_message_replies` table (reply thread)
- Assignment workflow (assigned_to_id FK)
- Status management (new → in_review → replied → closed)
- Tenant admin API for management

Core's `contact_messages` table includes `tenant_id` already to support this.

## Dependencies

None — Core is the base infrastructure module.
