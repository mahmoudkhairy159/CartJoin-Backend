# Admin Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Admin`
**Guard**: `auth:admin`
**Route file**: `admin-api.php` → prefix `/api/admin/`

## Responsibility

Manages the platform operator layer: authentication, admin user management,
role and permission management, and cross-tenant moderation and configuration.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Admin` | `admins` | `name`, `email`, `password`, `status`, `image` |
| `Role` | `roles` | `status`, `created_by_id/type`, `updated_by_id/type` |
| `RoleTranslation` | `role_translations` | `role_id`, `locale`, `name` |
| `AdminOTP` | `admin_o_t_ps` | `admin_id`, `otp`, `expires_at` |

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
