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
  F -->|User requests deletion| G[POST /api/user/account DELETE]
  G --> H[Soft-delete User record]
  H --> I[Anonymize PII fields after grace period]
  F -->|Tenant admin blocks user| J[PUT /api/tenant/users/{user} status=blocked]
  J --> K[All user tokens invalidated]
  K --> L[Login blocked while status=blocked]
```

## Admin-Side User Management

### Platform Admin (`/api/admin/users/`)
- View all users across all tenants
- Update user status (block / unblock)
- Export users to CSV
- Soft-delete user accounts (with PII anonymization)

### Tenant Admin (`/api/tenant/users/`)
- View users scoped to their tenant only
- Update user status within their tenant
- Import users from CSV (bulk registration)
- Export users to CSV

## User Import

```
POST /api/tenant/users/import    { file: CSV }
  → Preview first 5 rows for header validation
  → Admin confirms import
  → ImportUsersJob dispatched on imports queue
  → Job processes in 500-row batches
  → Errors collected per row (duplicate email, missing fields)
  → Completion notification sent to tenant admin
```

Import CSV columns: `name`, `email`, `phone`, `status`
Passwords not imported — user must use password reset flow.

## User Export

```
POST /api/tenant/users/export  { filters... }
  → ExportUsersJob dispatched on exports queue
  → Returns { job_id }
  → Poll GET /api/tenant/exports/{jobId}
  → Download when status = ready
```

## Social Auth

Users can link social accounts via `user_auth_providers`:
- Supported providers: Google, Apple, Facebook (configurable per platform)
- `POST /api/user/auth/social/{provider}` — exchange provider token for Sanctum token
- If email already exists: link provider to existing account
- If new: create account with `tenant_id` + return Sanctum token

## Account Deletion & GDPR

```
DELETE /api/user/account
  → Soft-delete user record (deleted_at set)
  → Invalidate all Sanctum tokens
  → Schedule anonymization job for 30 days later:
    - null name, email replaced with hash, null phone
    - preserve orders (anonymized User name/email in order snapshot)
    - keep analytics data (aggregated, no PII)
```

Tenant admins cannot restore a user-deleted account without platform admin authority.
