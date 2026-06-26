# User Management Workflow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## User Lifecycle

```mermaid
flowchart TD
  A[User registers or is imported] --> B[User account created with tenant_id]
  B --> C[Email / phone verification optional]
  C --> D[User is active and can log in]
  D --> E[User shops, places orders, manages profile]
  E --> F{Account status change}
  F -->|User requests deletion| G[Account self-delete via Auth module]
  G --> H[Stamp deleted_by_user_at soft-delete]
  F -->|Tenant admin toggles status| J[POST /api/tenant/v1/users/{id}/toggle-is-active]
  F -->|Tenant admin blocks user| J2[PUT /api/tenant/v1/users/{id} blocked=1]
  J2 --> K[Login blocked while blocked=1]
```

> **Auth & account lifecycle ownership:** registration, login, logout,
> forgot/reset password, OTP, social login, and account self-delete live in the
> **Auth** module (`Modules\Auth`) operating on the `User` model. The User
> module owns profile/preferences, FCM tokens, import/export, admin/tenant
> moderation, and restore. All tokens are **JWT** (`php-open-source-saver/jwt-auth`),
> not Sanctum.

## Admin-Side User Management

### Platform Admin (`/api/admin/v1/users/`)
- View all users across all tenants (`GET /`), per-tenant (`GET /tenant/{tenantId}`)
- Update a user, toggle active (`POST /{id}/toggle-is-active`)
- Restore a self-deleted account (`POST /{id}/restore-account`)
- Export (`POST /export`) and import (`POST /import`, `POST /import/validate`) via Excel
- Soft-delete user accounts (`DELETE /{id}`)
- RBAC via `acl.php` keys: `users.show|create|update|destroy|export|import`

### Tenant Admin (`/api/tenant/v1/users/`)
- View users **scoped to their own tenant only** (`tenant_id` resolved from the authenticated tenant admin; never from the request body)
- Update user status within their tenant, toggle active
- Import users from Excel (bulk registration), export users
- RBAC via `tenant_acl.php` keys (same `users.*` names, enforced by the `tenantPermission` middleware)
- **Tenant isolation:** a request for a user that does not belong to the caller's tenant returns **404, never 403** (existence is never leaked).

## User Import

```
POST /api/tenant/v1/users/import          { file: xlsx/xls/csv }
POST /api/admin/v1/users/import           { file, tenant_id }
POST /api/tenant/v1/users/import/validate { file }   (dry-run preview)
  → File validated (type + ≤10MB) and stored on the local disk
  → ImportUsersJob dispatched (uuid job_id returned)
  → Job processes in configurable chunks (default 1000)
  → Errors collected per row (duplicate email/phone, missing fields)
  → Result surfaced to the caller by job_id
```

- Accepted file types: `.xlsx`, `.xls`, `.csv` (max 10 MB).
- `override` flag controls whether existing rows are updated or skipped.
- Validate endpoint runs a `UsersImportPreview` dry-run and returns summary stats without persisting.

## User Export

```
POST /api/tenant/v1/users/export  { filters... }
POST /api/admin/v1/users/export   { filters... }
  → Count estimated; if 0, returns "no users found"
  → Otherwise streams an .xlsx download directly (UsersExport, chunked)
```

Export is **synchronous** and returns the binary file (no polling/job_id) in the current implementation.

## Social Auth

Users can link social accounts via `user_auth_providers`:
- Supported providers: Google, Apple, Facebook (configurable per platform)
- `POST /api/user/v1/auth/social/{provider}` — exchange provider token for a JWT (owned by the Auth module's `AuthService::socialLoginOrRegister`)
- If email already exists: link provider to existing account via `UserAuthProvider`
- If new: create account (random password) + return JWT

## Account Deletion & Restore

```
// Self-delete (Auth module): marks deleted_by_user_at and logs out
DELETE /api/user/v1/account

// Restore (platform admin only): clears deleted_by_user_at
POST /api/admin/v1/users/{id}/restore-account
```

Self-delete is a soft-delete (`deleted_by_user_at`); the user record is retained.
Restore is a platform-admin action that clears the soft-delete timestamp.
