# Admin Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Admin`
**Guard**: `auth:admin-api`
**Route file**: `admin-api.php` → prefix `/api/admin/`

## Responsibility

Manages the platform operator layer: authentication, admin user management,
role and permission management, and cross-tenant moderation and configuration.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Admin` | `admins` | `name`, `username`, `email`, `phone`, `birth_date`, `password`, `image`, `is_active`, `blocked`, `login_attempts`, `last_failed_login_at`, `last_login_at`, `role_id`, `created_by`, `updated_by` |
| `Role` | `roles` | `permission_type`, `permissions` (json), `created_by`, `updated_by` |
| `RoleTranslation` | `role_translations` | `role_id`, `locale`, `name`, `description` |
| `AdminOTP` | `admin_o_t_ps` | `admin_id`, `otp`, `expires_at` |

## Database Tables

### `admins`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `name` | varchar | — |
| `username` | varchar | unique; indexed |
| `email` | varchar | unique; nullable; indexed |
| `phone` | varchar | unique; nullable |
| `birth_date` | date | nullable |
| `password` | varchar | nullable |
| `image` | varchar | nullable |
| `is_active` | tinyint unsigned | default `1`; indexed |
| `blocked` | tinyint unsigned | default `0` |
| `login_attempts` | integer unsigned | default `0` |
| `last_failed_login_at` | timestamp | nullable |
| `last_login_at` | timestamp | nullable |
| `role_id` | bigint unsigned | soft ref (no FK) |
| `created_by` | bigint unsigned | nullable; soft ref (no FK) |
| `updated_by` | bigint unsigned | nullable; soft ref (no FK) |
| `remember_token` | varchar(100) | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `roles`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `permission_type` | varchar | nullable |
| `created_by` | bigint unsigned | nullable; soft ref (no FK) |
| `updated_by` | bigint unsigned | nullable; soft ref (no FK) |
| `permissions` | json | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `role_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `role_id` | bigint unsigned | FK → roles, cascade |
| `locale` | varchar | indexed |
| `name` | varchar | — |
| `description` | text | nullable |

Unique: `(role_id, locale)`

---

### `admin_o_t_ps`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `otp` | varchar | — |
| `admin_id` | bigint unsigned | FK → admins, cascade |
| `expires_at` | timestamp | — |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

## Services & Contracts

| Interface | Implementation |
|---|---|
| `AdminServiceInterface` | `AdminService` |
| `AuthServiceInterface` | `AuthService` |
| `PasswordResetServiceInterface` | `PasswordResetService` |
| `RoleServiceInterface` | `RoleService` |
| `PermissionServiceInterface` | `PermissionService` |

## Active API Endpoints

```
POST  /api/admin/auth/login
POST  /api/admin/auth/logout
POST  /api/admin/auth/forgot-password
POST  /api/admin/auth/reset-password
GET   /api/admin/auth/me

GET|POST         /api/admin/admins
GET|PUT|DELETE   /api/admin/admins/{admin}

GET|POST         /api/admin/roles
GET|PUT|DELETE   /api/admin/roles/{role}

GET              /api/admin/permissions
```

## ACL Permission Keys (`config/acl.php`)

```
admins.show / create / update / destroy / export
roles.show / create / update / destroy
```

## Commerce Extension Points

Every new commerce module adds its admin-side permission keys to its own
`config/acl.php`. The permission seeder merges all modules' ACL configs.

Platform admin commerce responsibilities:
- Cross-tenant product and vendor moderation
- Tenant suspension and reactivation
- Platform-wide revenue, payment health, and user growth reports
- Global configuration and area data management

## Dependencies

`Core`, `Tenant`, `User`, `Notification`
