# Vendor Admin Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Vendor\App\VendorAdmin`
**Guards**: `auth:vendor-api`, `auth:admin-api`
**Route files**: `vendor-api.php`, `admin-api.php`
**Priority**: P1 - required for marketplace operations

## Responsibility

Manages vendor staff accounts that operate through the dedicated `auth:vendor-api` guard. Vendor admins belong to vendor organizations and can work across multiple tenant marketplaces only where their vendor has an approved `tenant_vendors` relationship.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `VendorAdmin` | `vendor_admins` | `vendor_id`, `role_id` (FK→vendor_roles), `name`, `email`, `password`, `status`, `is_owner` |
| `VendorAdminOtp` | `vendor_admin_otps` | `vendor_admin_id`, `otp`, `type`, `expires_at` |
| `VendorRole` | `vendor_roles` | `permission_type`, `permissions` (JSON), `created_by`, `updated_by` |
| `VendorAdminInvite` | `vendor_admin_invites` | `vendor_id`, `email`, `role_id`, `token_hash`, `expires_at`, `accepted_at`, `invited_by_id`, `invited_by_type` |

## Database Tables

### `vendor_roles`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `permission_type` | varchar | nullable |
| `permissions` | json | nullable |
| `created_by` | bigint unsigned | nullable |
| `updated_by` | bigint unsigned | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(permission_type)`

---

### `vendor_admins`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_id` | bigint unsigned | FK → vendors, cascade |
| `role_id` | bigint unsigned | nullable; FK → vendor_roles, set null |
| `name` | varchar | — |
| `email` | varchar | unique |
| `password` | varchar | — |
| `status` | enum(active, inactive, suspended) | default `active` |
| `is_owner` | tinyint unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(vendor_id, status)`, `INDEX(role_id)`

---

### `vendor_admin_otps`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_admin_id` | bigint unsigned | FK → vendor_admins, cascade |
| `otp` | varchar | — |
| `type` | varchar | — |
| `expires_at` | timestamp | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `vendor_admin_invites`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_id` | bigint unsigned | FK → vendors, cascade |
| `email` | varchar | — |
| `role_id` | bigint unsigned | nullable |
| `token_hash` | varchar | — |
| `expires_at` | timestamp | nullable |
| `accepted_at` | timestamp | nullable |
| `invited_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `invited_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(vendor_id, email)`, `INDEX(token_hash)`

---

## Access Rules

- A vendor admin can manage only their own vendor profile, team, catalog, inventory, order items, and payouts.
- Every data query under `auth:vendor-api` includes both `vendor_id` and current `tenant_id` when the target data is tenant-owned.
- Team management is restricted to owner or `vendor.team.manage` permission.
- Platform admins can suspend vendor admins globally; tenant admins cannot edit vendor-admin identities directly.

## API Surface

```
GET    /api/vendor/team
POST   /api/vendor/team/invites
POST   /api/vendor/team/invites/{invite}/resend
DELETE /api/vendor/team/{vendorAdmin}
GET    /api/vendor/roles
POST   /api/vendor/roles
PUT    /api/vendor/roles/{role}
GET    /api/vendor/auth/my-tenants
POST   /api/vendor/auth/switch-tenant
```

## Events

- `VendorAdminInvited`
- `VendorAdminJoined`
- `VendorAdminSuspended`
- `VendorAdminTenantSwitched`

## TODOs

- [ ] Define vendor role permission keys.
- [ ] Add invite acceptance flow with token hashing.
- [ ] Add audit log entries for team and role changes.
- [ ] Add policy checks for every vendor team endpoint.
