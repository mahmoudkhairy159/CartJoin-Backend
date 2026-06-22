# Vendor Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Vendor`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api` (new dedicated guard)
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
Vendor admins authenticate through the dedicated `auth:vendor-api` guard using the
`VendorAdmin` model and `vendor_admins` table. This is entirely separate from:
- `Admin` (platform guard)
- `TenantAdmin` (tenant guard)
- `User` (user guard)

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
| `VendorAdmin` | `vendor_admins` | `vendor_id`, `role_id` (FK→vendor_roles), `name`, `email`, `password`, `status`, `is_owner` |
| `VendorAdminOTP` | `vendor_admin_otps` | `vendor_admin_id`, `otp`, `type`, `expires_at` |
| `TenantVendor` | `tenant_vendors` | `tenant_id`, `vendor_id`, `status` (pending\|approved\|suspended\|rejected), `commission_percentage`, `approved_by_id`, `approved_at`, `notes` |
| `VendorDocument` | `vendor_documents` | `vendor_id`, `type`, `path`, `status` |
| `VendorPayoutAccount` | `vendor_payout_accounts` | `vendor_id`, `tenant_id`, `provider`, `external_account_reference` (encrypted), `is_verified` |
| `VendorRole` | `vendor_roles` | `permission_type`, `permissions` (JSON), `created_by`, `updated_by` |
| `VendorAddress` | `vendor_addresses` | `vendor_id`, `tenant_id`, `type`, `country_id`, `state_id`, `city_id`, `line1`, `line2`, `postal_code`, `phone` |
| `VendorAdminInvite` | `vendor_admin_invites` | `vendor_id`, `email`, `role_id`, `token_hash`, `expires_at`, `accepted_at`, `invited_by_id`, `invited_by_type` |

---

## Database Tables

### `vendors`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `name` | varchar | — |
| `slug` | varchar | unique |
| `email` | varchar | unique |
| `phone` | varchar | nullable |
| `logo` | varchar | nullable |
| `description` | text | nullable |
| `website` | varchar | nullable |
| `status` | enum(active, suspended, inactive) | default `active` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(status)`

---

### `vendor_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_id` | bigint unsigned | FK → vendors, cascade |
| `locale` | varchar(10) | index |
| `name` | varchar | — |
| `description` | text | nullable |

Unique: `(vendor_id, locale)`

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

### `tenant_vendors`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `vendor_id` | bigint unsigned | FK → vendors, cascade |
| `status` | enum(pending, approved, suspended, rejected) | default `pending` |
| `commission_percentage` | decimal(5,2) | default `0` |
| `approved_by_id` | bigint unsigned | nullable |
| `approved_at` | timestamp | nullable |
| `notes` | text | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, vendor_id)`. Indexes: `INDEX(tenant_id, status)`, `INDEX(vendor_id, status)`

---

### `vendor_payout_accounts`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_id` | bigint unsigned | FK → vendors, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `provider` | varchar | — |
| `external_account_reference` | text | encrypted |
| `is_verified` | tinyint unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(vendor_id, tenant_id)`. Indexes: `INDEX(tenant_id)`

---

### `vendor_documents`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_id` | bigint unsigned | FK → vendors, cascade |
| `type` | varchar | — |
| `path` | varchar | — |
| `status` | enum(pending, approved, rejected) | default `pending` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(vendor_id)`

---

### `vendor_addresses`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_id` | bigint unsigned | FK → vendors, cascade |
| `tenant_id` | bigint unsigned | nullable (soft ref) |
| `type` | enum(legal, warehouse, office, returns) | default `office` |
| `country_id` | bigint unsigned | nullable (soft ref, no FK) |
| `state_id` | bigint unsigned | nullable (soft ref, no FK) |
| `city_id` | bigint unsigned | nullable (soft ref, no FK) |
| `line1` | varchar | nullable |
| `line2` | varchar | nullable |
| `postal_code` | varchar | nullable |
| `phone` | varchar | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(vendor_id)`, `INDEX(tenant_id, vendor_id)`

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

## Authentication — `auth:vendor-api` Guard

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

For `auth:vendor-api` routes, tenant context is derived from:
1. The `tenant_id` stored on the active Sanctum token's `tokenable` meta
2. OR `X-Tenant-ID` header, cross-checked against approved `tenant_vendors`

`ResolveVendorTenantMiddleware` validates the combination on every request:
```php
$vendorAdmin = auth('vendor')->user();
$tenantId    = request()->header('X-Tenant-ID') ?? tenant('id');

$approved = TenantVendor::where('vendor_id', $vendorAdmin->vendor_id)
    ->where('tenant_id', $tenantId)
    ->where('status', 'approved')
    ->exists();

if (!$approved) abort(403, 'Vendor not approved for this tenant');

tenancy()->initialize(Tenant::find($tenantId));
```

---

## Vendor Data Scope

All vendor-managed records carry **both** `vendor_id` and `tenant_id`.

A vendor admin query is automatically scoped:
```php
// VendorScope applied to vendor-owned models
->where('vendor_id', auth('vendor')->user()->vendor_id)
->where('tenant_id', tenant('id'))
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
// ─── Vendor self-service (auth:vendor-api) ─────────────────────────────────────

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
tenant_settings.vendor_product_auto_publish (unsignedTinyInteger, default 0)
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

## Dependencies

`Core`, `Tenant`, `User` (for user-facing vendor profile), `Notification`
