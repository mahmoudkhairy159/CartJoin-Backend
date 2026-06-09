# Vendor Admin Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Vendor\App\VendorAdmin`
**Guards**: `auth:vendor`, `auth:admin`
**Route files**: `vendor-api.php`, `admin-api.php`
**Priority**: P1 - required for marketplace operations

## Responsibility

Manages vendor staff accounts that operate through the dedicated `auth:vendor` guard. Vendor admins belong to vendor organizations and can work across multiple tenant marketplaces only where their vendor has an approved `tenant_vendors` relationship.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `VendorAdmin` | `vendor_admins` | `vendor_id`, `name`, `email`, `password`, `status`, `is_owner` |
| `VendorAdminOtp` | `vendor_admin_otps` | `vendor_admin_id`, `type`, `otp_hash`, `expires_at` |
| `VendorRole` | `vendor_roles` | `vendor_id`, `name`, `is_system` |
| `VendorRoleAdmin` | `vendor_role_admin` | `vendor_admin_id`, `vendor_role_id` |
| `VendorAdminInvite` | `vendor_admin_invites` | `vendor_id`, `email`, `role_id`, `token_hash`, `expires_at`, `accepted_at` |

## Access Rules

- A vendor admin can manage only their own vendor profile, team, catalog, inventory, order items, and payouts.
- Every data query under `auth:vendor` includes both `vendor_id` and current `tenant_id` when the target data is tenant-owned.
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
