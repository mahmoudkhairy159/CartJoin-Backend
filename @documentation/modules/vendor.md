# Vendor Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Vendor`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:vendor` (new dedicated guard)
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`
**Priority**: P1 - core marketplace module; required for vendor and vendor-admin workflows

---

## Core Architectural Decisions

### Vendors Are Independent Organizations
A `Vendor` is not owned by a single tenant. It is a standalone business entity
(e.g. "Nike", "Samsung Egypt") that can apply to sell on one or more tenant
storefronts. The relationship between a vendor and a tenant is many-to-many,
managed through the `tenant_vendors` pivot table.

### Vendor Admins Have Their Own Guard
Vendor admins authenticate through the dedicated `auth:vendor` guard using the
`VendorAdmin` model and `vendor_admins` table. This is entirely separate from:
- `Admin` (platform guard)
- `TenantAdmin` (tenant guard)
- `User` (customer guard)

A vendor admin can belong to one vendor organization but interact with multiple
tenants (those where their vendor has been approved).

### Dual Scoping: vendor_id + tenant_id
All vendor-managed catalog data (products, inventory) carries both `vendor_id`
and `tenant_id`. When a vendor admin is active:
- Their **identity** is scoped by `vendor_id`
- Their **workspace** is scoped by the resolved tenant context (`X-Tenant-ID`)
- They can only access data where both `vendor_id` AND `tenant_id` match an
  approved `tenant_vendors` row

---

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Vendor` | `vendors` | `id`, `name`, `slug`, `email`, `phone`, `logo`, `description`, `website`, `status` (active\|suspended\|inactive) — **no `tenant_id`** |
| `VendorTranslation` | `vendor_translations` | `vendor_id`, `locale`, `name`, `description` |
| `VendorAdmin` | `vendor_admins` | `vendor_id`, `name`, `email`, `password`, `status`, `is_owner`, `created_at`, `updated_at`, `deleted_at` |
| `VendorAdminOTP` | `vendor_admin_otps` | `vendor_admin_id`, `otp` (hashed), `type`, `expires_at` |
| `TenantVendor` | `tenant_vendors` | `tenant_id`, `vendor_id`, `status` (pending\|approved\|suspended\|rejected), `commission_percentage`, `approved_by_id` (FK tenant_admins), `approved_at`, `notes` |
| `VendorDocument` | `vendor_documents` | `vendor_id`, `type`, `file_path`, `status` |
| `VendorPayoutAccount` | `vendor_payout_accounts` | `vendor_id`, `tenant_id`, `provider`, `external_account_reference` (encrypted), `is_verified` |
| `VendorRole` | `vendor_roles` | `vendor_id`, `name` |
| `VendorRoleAdmin` | `vendor_role_admin` | `vendor_admin_id`, `vendor_role_id` |

---

## Database Schema

```sql
-- Vendor organization (global, NOT tenant-scoped)
vendors
  id, name, slug, email, phone, logo, description, website,
  status (active|suspended|inactive),
  created_at, updated_at, deleted_at
  UNIQUE(slug)

vendor_translations
  id, vendor_id, locale, name, description

-- Vendor admin accounts (own guard, own table)
vendor_admins
  id, vendor_id,
  name, email (unique), password,
  status (active|inactive|suspended),
  is_owner (bool),
  created_at, updated_at, deleted_at
  UNIQUE(email)
  INDEX(vendor_id, status)

vendor_admin_otps
  id, vendor_admin_id, otp (hashed), type, expires_at

-- Many-to-many: which vendors are approved on which tenants
tenant_vendors
  id, tenant_id, vendor_id,
  status (pending|approved|suspended|rejected),
  commission_percentage (decimal 5,2),
  approved_by_id (FK tenant_admins, nullable),
  approved_at (nullable),
  notes (text, nullable),
  created_at, updated_at
  UNIQUE(tenant_id, vendor_id)
  INDEX(tenant_id, status)
  INDEX(vendor_id, status)

-- Per-tenant payout configuration for a vendor
vendor_payout_accounts
  id, vendor_id, tenant_id,
  provider, external_account_reference (encrypted),
  is_verified (bool)
  UNIQUE(vendor_id, tenant_id)

-- Vendor roles (scoped to vendor, not tenant)
vendor_roles
  id, vendor_id, name, created_at, updated_at

vendor_role_admin  (pivot)
  vendor_admin_id, vendor_role_id

vendor_documents
  id, vendor_id, type, file_path, status, created_at, updated_at
```

---

## Services & Contracts

| Interface | Implementation |
|---|---|
| `VendorServiceInterface` | `VendorService` |
| `VendorAuthServiceInterface` | `VendorAuthService` |
| `TenantVendorServiceInterface` | `TenantVendorService` |

### Key Service Methods — VendorService
- `list(array $filters): LengthAwarePaginator` — cross-tenant vendor directory
- `create(array $data): Vendor` — vendor self-registration
- `update(Vendor $vendor, array $data): Vendor`
- `getTenantsForVendor(Vendor $vendor): Collection` — tenants where this vendor is active

### Key Service Methods — TenantVendorService
- `apply(Vendor $vendor, int $tenantId): TenantVendor` — vendor applies to a tenant
- `approve(TenantVendor $tv, TenantAdmin $actor): TenantVendor` — fires `VendorApproved`
- `reject(TenantVendor $tv, string $reason): TenantVendor`
- `suspend(TenantVendor $tv, string $reason): TenantVendor`
- `reactivate(TenantVendor $tv): TenantVendor`
- `isApproved(int $vendorId, int $tenantId): bool` — used by middleware

### Key Service Methods — VendorAuthService
- `login(array $credentials): VendorLoginResult`
- `logout(VendorAdmin $admin): void`
- `forgotPassword(string $email): void`
- `resetPassword(array $data): void`

---

## Authentication — `auth:vendor` Guard

```php
// config/auth.php
'guards' => [
    'vendor' => [
        'driver'   => 'sanctum',
        'provider' => 'vendor_admins',
    ],
],
'providers' => [
    'vendor_admins' => [
        'driver' => 'eloquent',
        'model'  => Modules\Vendor\App\Models\VendorAdmin::class,
    ],
],
```

### Vendor Login Flow

```
POST /api/vendor/auth/login   { email, password, tenant_id }
  → Authenticate VendorAdmin by email + password
  → Verify VendorAdmin.status = active
  → Verify tenant_vendors row exists with status = approved
    for this vendor + tenant_id
  → Issue Sanctum token
  → Return VendorAdminResource + token
```

`tenant_id` is required at login because it establishes the workspace context.
The vendor admin can log in to different tenants in separate sessions using
different tokens.

### Vendor Tenant Resolution

For `auth:vendor` routes, tenant context is derived from:
1. The `tenant_id` stored on the active Sanctum token's `tokenable` meta
2. OR `X-Tenant-ID` header, cross-checked against approved `tenant_vendors`

`ResolveVendorTenantMiddleware` validates the combination on every request:
```php
$vendorAdmin = auth('vendor')->user();
$tenantId    = request()->header('X-Tenant-ID') ?? $vendorAdmin->currentTenantId();

$approved = TenantVendor::where('vendor_id', $vendorAdmin->vendor_id)
    ->where('tenant_id', $tenantId)
    ->where('status', 'approved')
    ->exists();

if (!$approved) abort(403, 'Vendor not approved for this tenant');

app()->instance('current_tenant', Tenant::find($tenantId));
```

---

## Vendor Data Scope

All vendor-managed records carry **both** `vendor_id` and `tenant_id`.

A vendor admin query is automatically scoped:
```php
// VendorScope applied to vendor-owned models
->where('vendor_id', auth('vendor')->user()->vendor_id)
->where('tenant_id', currentTenantId())
```

A vendor admin:
- Can manage products **within the current tenant** that belong to their vendor
- Can view orders containing their products within the current tenant
- Cannot see another vendor's products even on the same tenant
- Cannot see any data on a tenant where their vendor is not approved

---

## Vendor Permissions (Vendor RBAC)

Vendor roles are scoped to the vendor organization (not per-tenant), but
permission checks always implicitly include tenant validation.

```
// vendor/config/acl.php
vendor.products.show / create / update / destroy / publish
vendor.inventory.show / adjust
vendor.orders.show / update_shipping
vendor.payouts.show
vendor.profile.update
vendor.team.manage      (invite/remove other vendor admins)
```

---

## Tenant–Vendor Relationship Status Machine

```
(Vendor applies to Tenant)
pending
  ├── approved  (tenant admin approves)
  └── rejected  (tenant admin rejects — vendor can re-apply)

approved
  └── suspended (tenant admin suspends — hides all vendor products on this tenant)

suspended
  └── approved  (tenant admin reactivates)
```

Each status change fires an event. The vendor's products on that tenant become
invisible to the storefront when the status is anything other than `approved`.

---

## Vendor Switching Between Tenants

A vendor admin can manage multiple tenant workspaces:

```
GET  /api/vendor/auth/my-tenants
→ Returns list of tenants where this vendor admin's vendor is approved
→ { tenant_id, tenant_name, tenant_domain, status, commission_percentage }

POST /api/vendor/auth/switch-tenant   { tenant_id }
→ Validates approved relationship
→ Issues new Sanctum token with new tenant context
→ Client uses this token for subsequent requests in the new workspace
```

---

## ACL Permission Keys (`config/acl.php`)

**In vendor module (vendor ACL):**
```
vendor.products.show / create / update / destroy / publish / import / export
vendor.inventory.show / adjust
vendor.orders.show / fulfill
vendor.payouts.show
vendor.profile.update
vendor.team.manage
vendor.documents.manage
```

**In tenant admin module (tenant controls vendors):**
```
catalog.vendors.show
catalog.vendors.approve
catalog.vendors.reject
catalog.vendors.suspend
catalog.vendors.commission.update
```

---

## API Endpoints

```
// ─── Vendor self-service (auth:vendor) ─────────────────────────────────────

// Auth
POST   /api/vendor/auth/login
POST   /api/vendor/auth/logout
POST   /api/vendor/auth/forgot-password
POST   /api/vendor/auth/reset-password
GET    /api/vendor/auth/me
GET    /api/vendor/auth/my-tenants
POST   /api/vendor/auth/switch-tenant      { tenant_id }

// Profile & Team
GET|PUT  /api/vendor/profile
GET|POST /api/vendor/team
PUT|DELETE /api/vendor/team/{vendorAdmin}
GET|PUT  /api/vendor/roles
GET|POST /api/vendor/documents
GET|PUT  /api/vendor/payout-account

// Products (scoped to vendor_id + current tenant)
GET|POST         /api/vendor/products
GET|PUT|DELETE   /api/vendor/products/{product}
POST             /api/vendor/products/{product}/submit-for-review
POST             /api/vendor/products/{product}/variants
PUT|DELETE       /api/vendor/products/{product}/variants/{variant}
POST             /api/vendor/products/{product}/images
POST             /api/vendor/products/import
GET              /api/vendor/products/export

// Inventory (own vendor + current tenant)
GET              /api/vendor/inventory/balances
POST             /api/vendor/inventory/adjustments
GET              /api/vendor/inventory/movements

// Orders (only items belonging to this vendor)
GET              /api/vendor/orders
GET              /api/vendor/orders/{order}
PUT              /api/vendor/orders/{order}/fulfill      (mark shipped)
GET              /api/vendor/orders/export

// Reports
GET              /api/vendor/reports/revenue
GET              /api/vendor/reports/products/top
GET              /api/vendor/dashboard

// ─── Tenant admin (manages their vendor relationships) ──────────────────────

GET              /api/tenant/vendors                      (vendors approved/pending)
GET              /api/tenant/vendors/{vendor}
POST             /api/tenant/vendors/invite               { vendor_email }
POST             /api/tenant/vendors/{vendor}/approve
POST             /api/tenant/vendors/{vendor}/reject      { reason }
POST             /api/tenant/vendors/{vendor}/suspend     { reason }
POST             /api/tenant/vendors/{vendor}/reactivate
PUT              /api/tenant/vendors/{vendor}/commission  { percentage }
GET              /api/tenant/vendors/{vendor}/products
GET              /api/tenant/vendors/{vendor}/orders

// ─── Admin (platform-level) ─────────────────────────────────────────────────

GET              /api/admin/vendors                       (all vendors cross-tenant)
GET|PUT          /api/admin/vendors/{vendor}
POST             /api/admin/vendors/{vendor}/suspend      (platform suspension)
POST             /api/admin/vendors/{vendor}/activate
GET              /api/admin/vendor-admins
GET|PUT|DELETE   /api/admin/vendor-admins/{vendorAdmin}
```

---

## Product Publication Workflow (Vendor-Managed Products)

A vendor admin can create and edit products, but publication on the tenant
storefront may require tenant admin approval (configurable):

```
tenant_settings.vendor_product_auto_publish (bool, default false)
```

When `false`:
```
Vendor creates product (status = draft)
  → Vendor submits for review: POST /api/vendor/products/{id}/submit-for-review
  → Product status → under_review
  → Tenant admin is notified
  → Tenant admin approves/rejects via:
      POST /api/tenant/products/{id}/approve
      POST /api/tenant/products/{id}/reject
  → On approval: status → active, product visible on storefront
```

When `true`: vendor can publish directly without tenant approval.

---

## Events

| Event | Fired When | Listener Action |
|---|---|---|
| `VendorAppliedToTenant` | Vendor applies to a tenant | Notify tenant admin |
| `VendorApproved` | `tenant_vendors.status = approved` | Email vendor admin |
| `VendorRejected` | `tenant_vendors.status = rejected` | Email vendor admin with reason |
| `VendorSuspended` | `tenant_vendors.status = suspended` | Email vendor admin, hide products |
| `VendorReactivated` | `tenant_vendors.status = approved` (from suspended) | Email vendor admin |
| `VendorProductSubmitted` | Product submitted for review | Notify tenant admin |
| `VendorProductApproved` | Tenant approves vendor product | Notify vendor admin |
| `VendorProductRejected` | Tenant rejects vendor product | Notify vendor admin |

---

## Migration Notes

- `vendors.tenant_id` column must be **removed** (vendors are no longer tenant-owned)
- Add `tenant_vendors` pivot table
- Add `vendor_admins` table (new)
- Add `vendor_admin_otps` table (new)
- Add `vendor_roles` and `vendor_role_admin` tables (new)
- `vendor_payout_accounts` keeps `tenant_id` (payout config is per tenant relationship)
- Products keep `vendor_id` + `tenant_id` (product belongs to vendor's catalog on a specific tenant)

---

## Dependencies

`Core`, `Tenant`, `User` (for customer-facing vendor profile), `Notification`
