# Vendor Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor data. Vendors are global organizations that can be approved onto one or more tenants. All architecture, workflows, permissions, and module planning must respect these relationships.

**Namespace**: `Modules\Vendor`
**Guards**: `admin-api`, `tenant-api`, `vendor-api`, `user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Route prefixes**: `api/admin/v1`, `api/tenant/v1`, `api/vendor/v1`, `api/user/v1`
**Priority**: P1 — core marketplace module; required for vendor and vendor-admin workflows

> **Status (implemented):** Vendor CRUD, the `tenant_vendors` marketplace association
> (onboard + approve/suspend/reject/mark-pending/commission with a guarded status state
> machine), the `vendor_addresses` sub-resource, the `vendor_documents` verification flow,
> and the `vendor_payout_accounts` sub-resource are fully built across the three relevant
> audience surfaces (admin / vendor-portal / tenant). The vendor-portal surface is fully
> dual-scoped by `ResolveVendorTenantMiddleware` (`vendor_id` from JWT + approved
> `tenant_id` from `X-Tenant-ID`). **Full vendor-admin authentication** (login, OTP
> password reset, profile, FCM, account self-service) is implemented in the `Auth` module
> against the `vendor-api` JWT guard. Catalog/inventory/orders live in their own modules
> and are tracked in the roadmap. Since 2026-09-05 `Vendor hasMany orders` through
> `orders.vendor_id` (nullable FK, `nullOnDelete`; checkout creates one order per vendor
> group and stamps the column) — the vendor portal's `/api/vendor/v1/orders` surface is
> scoped on that column, and Admin/Tenant order lists accept `?vendor_id=` and embed
> `vendor {id, name, slug}`. See [order.md](order.md) §4.

> **Feature 077 route coverage:** every real vendor route group is either
> workspace-scoped or explicitly global. Category, Tax, Reports, and
> tenant-specific Notification routes now mount the shared workspace middleware;
> Area, Currency, and Auth are the named global exceptions.
>
> **`030-vendor-audit` (merged `2026-07-28`):** closed the rollout's second Critical
> dual-scoping gap on `vendor-api` (Principle IV), shipped the missing `tenant_acl.php`
> / `vendor_acl.php` registries, dropped the dead `vendors.name` column, fixed the
> `vendor.name` N+1 (eager-load `vendor.translations`), and registered the
> `Modules/Vendor/tests` suite (tests written, not yet executed).

---

> The platform vendor cap counts approved links per tenant. Suspended, pending, and rejected links do not use a slot.

## Core Architectural Decisions

### Vendors Are Independent Organizations
A `Vendor` is not owned by a single tenant. It is a standalone business entity
(e.g. "Nike", "Samsung Egypt") that can be approved to sell on one or more tenant
storefronts. The relationship between a vendor and a tenant is many-to-many,
managed through the `tenant_vendors` pivot table.

### Vendor Admins Authenticate via a Dedicated JWT Guard
Vendor admins authenticate through the dedicated `vendor-api` guard (JWT,
`PHPOpenSourceSaver\JWTAuth`) using the `VendorAdmin` model (which lives in the
`VendorAdmin` module) and `vendor_admins` table. This is entirely separate from:

| Guard | Provider | Model | Surface |
|---|---|---|---|
| `admin-api` | `admins` | `Admin` | Platform admin |
| `tenant-api` | `tenant-admins` | `TenantAdmin` | Tenant admin |
| `vendor-api` | `vendor-admins` | `VendorAdmin` | Vendor admin (this module) |
| `user-api` | `users` | `User` | Storefront customer |

> **Note:** Earlier planning referenced `auth:vendor` with Sanctum tokens and a
> `tenant_id` baked into the token. The **implemented** reality is a stateless JWT
> `vendor-api` guard. Vendor tenant workspace context (when needed by catalog modules)
> is resolved per-request, not stored on the token.

### Vendor Isolation = Dual Scope (Constitution Principle IV)
All vendor-portal (`vendor-api`) queries are **dual-scoped**: by the
authenticated vendor admin's `vendor_id` (from
`Auth::guard('vendor-api')->user()->vendor_id` — **never** the request body)
**AND** by the active tenant workspace resolved from the `X-Tenant-ID` header.

`Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware` enforces this
on **every** `vendor-api` route (registered on the route group in
`VendorServiceProvider`/`RouteServiceProvider`). For each request it:

1. reads `tenant_id` from the `X-Tenant-ID` header (never the body);
2. validates a `tenant_vendors` row exists for the exact
   `(auth.vendor_id, tenant_id)` pair with `status = approved`;
3. on a missing / invalid / non-approved workspace, returns **404, not 403**
   (anti-enumeration — "no relationship", "pending", "suspended", and
   "rejected" are indistinguishable to the caller);
4. on success, merges the resolved `tenant_id` into the request **once**, so
   controllers/repositories read it via `request()->input('tenant_id')` instead
   of re-querying per call (resolve-once-and-cache; the relationship cannot
   change mid-request).

`vendor_payout_accounts` (which carries a non-nullable `tenant_id`, unique per
`(vendor_id, tenant_id)` pair) is dual-filtered at the row level: a payout
account tied to Tenant B is invisible when the active workspace is Tenant A,
even though both rows share the caller's `vendor_id`. `vendor_addresses` and
`vendor_documents` are vendor-scoped by schema (nullable / no `tenant_id`);
their tenant dimension is enforced upstream by the middleware, which rejects any
request whose `X-Tenant-ID` does not resolve to an approved workspace before
the controller is reached. Cross-vendor access still maps to a **404, not 403**,
mirroring Constitution Principle I.

> Implemented in `030-vendor-audit` (Principle IV, NON-NEGOTIABLE). Pinned by
> `Modules/Vendor/tests/Feature/VendorPortalDualScopingTest.php`.

### `is_active`, not `status`
The `vendors` table uses an `is_active` (unsigned tinyint) column, **not** a `status`
enum. The same applies to `vendor_admins`. The `tenant_vendors` pivot **does** use a
`status` column — an `unsignedTinyInteger` persisted as
`1=pending, 2=approved, 3=suspended, 4=rejected` (see the `TenantVendorStatus` int-backed
enum, cast on the `TenantVendor` model). `vendor_documents.status` uses the current integer-backed `VendorDocumentStatus` (1=pending, 2=approved, 3=rejected).

---

## Module Ownership Split

The vendor domain is split across two modules, mirroring the `Tenant`/`TenantAdmin` split:

| Module | Owns |
|---|---|
| **`Modules\Vendor`** (this doc) | The org entity: `Vendor`, `VendorTranslation`, `TenantVendor`, `VendorDocument`, `VendorPayoutAccount`, `VendorAddress` + all their migrations/filters. |
| **`Modules\VendorAdmin`** (see [vendor-admin.md](vendor-admin.md)) | The authenticated actor: `VendorAdmin`, `VendorRole`, `VendorAdminOtp`, `VendorAdminInvite`, `VendorAdminProfile`, `VendorAdminAddress` + their migrations/filters. |

---

## Layering (Controller → Service → Repository → Model)

Every entity follows the shared base layer (`Modules\BaseModule`):

- **Controllers** extend `BaseController`, set `$guard` + `Auth::setDefaultDriver(...)`,
  apply `auth:<guard>` + `permission:`/`tenantPermission:`/`vendorPermission:` middleware,
  and delegate to inherited `handleIndex/handleShow/handleStore/handleUpdate/handleDestroy`.
- **Services** extend `BaseService`, expose `getRepository()`, and own transactions.
- **Repositories** extend `CustomBaseRepository` (Prettus-based) with a `model(): string` method.
- **Models** use `EloquentFilter\Filterable` + `modelFilter()` returning a `ModelFilter`.
- **API Resources** live in the lowercase `App/resources/` directory (PSR-4 `App/` → `App/`).

### Services & Contracts (implemented)

| Interface | Implementation |
|---|---|
| `VendorServiceInterface` | `VendorService` |
| `TenantVendorServiceInterface` | `TenantVendorService` |
| `VendorAddressServiceInterface` | `VendorAddressService` |
| `VendorDocumentServiceInterface` | `VendorDocumentService` |
| `VendorPayoutAccountServiceInterface` | `VendorPayoutAccountService` |

All five are bound in `VendorServiceProvider::registerServices()`.

### Key Service Methods

**`VendorService`**
- `getAll/createOne/findOneById/updateOne/deleteOne` (inherited via `BaseService`)
- `createOne` — generates a unique `slug` from the translated name + uploads the logo in one transaction
- `findBySlug(string $slug)`
- `toggleIsActive(int $id): bool`
- `export/import/validateImport` — Excel import/export with a queued `ImportVendorsJob`

**`TenantVendorService`** — status machine + commission + onboarding
- `createOne(array $data)` — onboards a vendor onto a tenant (admin `store`); status forced
  to `pending` (`approved_by_id`/`approved_at` null until an approve action); composite
  unique `(tenant_id, vendor_id)` violation → 422 (`duplicate-association`)
- `approve(int $id, ?int $approverId = null)` — transitions to `approved`, records `approved_by_id`/`approved_at`, persists `notes` when supplied
- `suspend(int $id)` / `reject(int $id)` / `markPending(int $id)` — each routes through the
  guarded state machine; illegal transitions throw `InvalidTenantVendorTransitionException`
  (mapped to 422 `invalid-transition`)
- `updateCommission(int $id, float $commissionPercentage)` — wrapped in `DB::transaction`
- `findOneByTenantId/listByTenantId` — tenant-scoped reads (404 on cross-tenant).
  `listByTenantId` exposes `with`/`perPage` as named-callable parameters.

**`VendorDocumentService`** — verification document upload (`UploadFileTrait`)
- `createOne/createForVendor` — uploads `path` to `VendorDocument::FILES_DIRECTORY` (`vendor-documents`) in a transaction; `createForVendor` forces `vendor_id` from the authenticated vendor
- `updateOne` — replaces + deletes the old file when a new one is uploaded
- `deleteOne` — removes the uploaded file
- `approve(int $id)` / `reject(int $id)` — admin-only status flip
- `findOneByVendorId/listByTenantId` — vendor-scoped reads (404 on cross-vendor)

**`VendorPayoutAccountService`** — payout-account CRUD + verification
- `createOne/createForVendor` — composite unique `(vendor_id, tenant_id)` race protected:
  catches `QueryException` SQLSTATE 23000 → `DuplicatePayoutAccountException` (422 `duplicate-account`)
- `updateOne/updateForVendor` — same unique protection; vendor variants force `vendor_id`
  and strip `is_verified`, and make `tenant_id` immutable
- `deleteOne/deleteForVendor` — vendor-scoped delete
- `verify(int $id)` / `unverify(int $id)` — admin-only `is_verified` flip
- `findOneByVendorId/listByVendorId` + `findOneByTenantId/listByTenantId` — vendor- and
  tenant-scoped reads (404 on cross-scope)

**`VendorAddressService`** — vendor address sub-resource
- `listByVendorId/findOneByVendorId` — vendor-portal scope
- `listByTenantId/findOneByTenantId` — tenant scope (includes an address if its `tenant_id` matches **or** its vendor is `approved` on the tenant via `tenant_vendors`; resolves the `approved` value via `TenantVendorStatus::fromKey('approved')`)

---

## Database Tables

### `vendors`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `slug` | varchar | unique |
| `email` | varchar | unique |
| `phone` | varchar | nullable |
| `logo` | varchar | nullable |
| `description` | text | nullable |
| `website` | varchar | nullable |
| `is_active` | unsigned tinyint | default `1` (NOT a `status` enum) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

> The translatable `name` (and `description`) live on `vendor_translations`
> (`astrotomic/laravel-translatable`), NOT on this base table. The dead base
> `name` column that existed only in the migration was dropped in
> `030-vendor-audit` (REQ-030-005) — it was never in `Vendor::$fillable` and
> never written by the service.

Indexes: `INDEX(is_active)`. (No audit morphs, no `code`, no `tenant_id`.)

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

### `tenant_vendors` (vendor ↔ tenant pivot)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `vendor_id` | bigint unsigned | FK → vendors, cascade |
| `status` | unsigned tinyint | `1=pending, 2=approved, 3=suspended, 4=rejected`; default `1`; cast to `TenantVendorStatus` |
| `commission_percentage` | decimal(5,2) | default `0` |
| `approved_by_id` | bigint unsigned | nullable |
| `approved_at` | timestamp | nullable |
| `notes` | text | nullable |
| `created_at` / `updated_at` | timestamp | — |

Unique: `(tenant_id, vendor_id)`. Indexes: `INDEX(tenant_id, status)`, `INDEX(vendor_id, status)`

---

### `vendor_documents`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_id` | bigint unsigned | FK → vendors, cascade |
| `type` | varchar | whitelist validated against `VendorDocumentType` enum |
| `path` | varchar | relative path under the `vendor-documents` disk |
| `status` | enum(pending, approved, rejected) | default `pending`; admin-only — vendor portal cannot set it |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `INDEX(vendor_id)`. The model appends a `url` accessor (`getFileUrl(path)`) and
exposes a `vendor()` relation. `type` is validated by the `VendorDocumentType` backed enum
(`trade_license, tax_certificate, bank_statement, identity_document, other`).

---

### `vendor_payout_accounts`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_id` | bigint unsigned | FK → vendors, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `provider` | varchar | — |
| `external_account_reference` | text | masked in list responses, full on single `show` (tenant surface always masked) |
| `is_verified` | unsigned tinyint | default `0`; cast to `boolean` on the model; admin-only |
| `created_at` / `updated_at` | timestamp | — |

Unique: `(vendor_id, tenant_id)`. Indexes: `INDEX(tenant_id)`

---

### `vendor_addresses` (many-per-vendor; full CRUD sub-resource)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `vendor_id` | bigint unsigned | FK → vendors, cascade |
| `tenant_id` | bigint unsigned | nullable (soft ref) |
| `type` | enum(legal, warehouse, office, returns) | default `office` |
| `country_id` / `state_id` / `city_id` | bigint unsigned | nullable (soft refs, no FK) |
| `line1` / `line2` | varchar | nullable |
| `postal_code` | varchar | nullable |
| `phone` | varchar | nullable |
| `created_at` / `updated_at` | timestamp | — |

Indexes: `INDEX(vendor_id)`, `INDEX(tenant_id, vendor_id)`

> The `type` column is cast to the `VendorAddressType` enum on the model. This is a
> distinct concern from `vendor_admin_addresses` (1:1 personal address per vendor *admin*
> person, see vendor-admin.md).

---

## RBAC (config/acl.php)

The Vendor module contributes four groups to the global **admin** ACL tree
(merged into `config('acl')`, surfaced by `core()->getACL()`):

```
vendors              (sort 53): vendors.show | create | update | destroy | export | import
tenant-vendors       (sort 54): tenant-vendors.show | create | approve | suspend | pending | reject | commission-update
vendor-documents     (sort 55): vendor-documents.show | create | update | destroy | approve | reject
vendor-payout-accounts (sort 56): vendor-payout-accounts.show | create | update | destroy | verify
```

The `tenant-vendors.create` and `tenant-vendors.pending` keys are newly added (Feature 3
audit). The `vendorPermission:` / `tenantPermission:` middlewares match the key strings
against the stored role permissions, so the vendor-portal and tenant surfaces reuse the
same keys (e.g. `vendor-documents.show`, `vendor-payout-accounts.show`).

### Tenant-surface ACL (config/tenant_acl.php)

The Vendor module also ships `config/tenant_acl.php` (merged into
`config('tenant-acl')`, surfaced by `core()->getTenantACL()`), registering every
`tenantPermission:` key its tenant-surface controllers gate on (added in
`030-vendor-audit` / Principle IV registry-completeness):

```
tenant-vendors         (sort 40): tenant-vendors.show | approve | suspend | pending | reject | commission-update
vendor-payout-accounts (sort 41): vendor-payout-accounts.show
```

### Vendor-portal ACL (config/vendor_acl.php)

The Vendor module owns `config/vendor_acl.php` (merged into `config('vendor-acl')`,
surfaced by `core()->getVendorACL()`), registering the vendor-portal resource keys its
own controllers gate on (added in `030-vendor-audit`):

```
vendor-documents       (sort 20): vendor-documents.show | create
vendor-payout-accounts (sort 21): vendor-payout-accounts.show | create | update | destroy
```

Vendor **staff/role/profile** permissions (`my-vendor.*`, `vendor-staff.*`,
`vendor-roles.*`) remain owned by the `VendorAdmin` module's
`config/vendor_acl.php` — a different concern. Splitting ownership this way matches the
project convention that each module ships the ACL config for the keys its own
controllers use.

---

## API Endpoints (implemented)

All routes are namespaced under `Route::prefix('v1')->name('<surface>.')`.

### Vendor org (Admin surface — `api/admin/v1`, guard `admin-api`, `permission:` middleware)
```
GET    /vendors                         vendors.index
GET    /vendors/list-dropdown           vendors.listDropdown
GET    /vendors/{id}                    vendors.show
POST   /vendors                         vendors.store
PUT    /vendors/{id}                    vendors.update
DELETE /vendors/{id}                    vendors.destroy
PUT    /vendors/{id}/toggle-is-active   vendors.toggle-is-active
POST   /vendors/export                  vendors.export
POST   /vendors/import                  vendors.import
POST   /vendors/import/validate         vendors.import.validate
```

### Tenant–Vendor association (Admin surface)
```
GET    /tenant-vendors                  tenant-vendors.index
POST   /tenant-vendors                  tenant-vendors.store          (onboard vendor onto tenant; status forced pending)
GET    /tenant-vendors/{id}             tenant-vendors.show
POST   /tenant-vendors/{id}/approve     tenant-vendors.approve
POST   /tenant-vendors/{id}/suspend     tenant-vendors.suspend
POST   /tenant-vendors/{id}/reject      tenant-vendors.reject
POST   /tenant-vendors/{id}/pending     tenant-vendors.pending
POST   /tenant-vendors/{id}/commission  tenant-vendors.commission
```

### Vendor addresses (Admin surface — full CRUD)
```
GET    /vendor-addresses                vendor-addresses.index
POST   /vendor-addresses                vendor-addresses.store
PUT    /vendor-addresses/{id}           vendor-addresses.update
DELETE /vendor-addresses/{id}           vendor-addresses.destroy
GET    /vendor-addresses/{id}           vendor-addresses.show
```

### Vendor documents (Admin surface — full CRUD + approve/reject)
```
GET    /vendor-documents                vendor-documents.index
POST   /vendor-documents                vendor-documents.store        (multipart `path` file)
GET    /vendor-documents/{id}           vendor-documents.show
PUT    /vendor-documents/{id}           vendor-documents.update
DELETE /vendor-documents/{id}           vendor-documents.destroy
POST   /vendor-documents/{id}/approve   vendor-documents.approve
POST   /vendor-documents/{id}/reject    vendor-documents.reject
```

### Vendor payout accounts (Admin surface — full CRUD + verify/unverify)
```
GET    /vendor-payout-accounts               vendor-payout-accounts.index
POST   /vendor-payout-accounts               vendor-payout-accounts.store
GET    /vendor-payout-accounts/{id}          vendor-payout-accounts.show
PUT    /vendor-payout-accounts/{id}          vendor-payout-accounts.update
DELETE /vendor-payout-accounts/{id}          vendor-payout-accounts.destroy
POST   /vendor-payout-accounts/{id}/verify   vendor-payout-accounts.verify
POST   /vendor-payout-accounts/{id}/unverify vendor-payout-accounts.unverify
```

### Tenant surface (`api/tenant/v1`, guard `tenant-api`, `tenantPermission:` middleware)
```
# Tenant–Vendor association (force-scoped to authenticated tenant; 404 on cross-tenant)
GET    /tenant-vendors                  tenant-vendors.index
GET    /tenant-vendors/{id}             tenant-vendors.show
POST   /tenant-vendors/{id}/approve     tenant-vendors.approve
POST   /tenant-vendors/{id}/suspend     tenant-vendors.suspend
POST   /tenant-vendors/{id}/reject      tenant-vendors.reject
POST   /tenant-vendors/{id}/pending     tenant-vendors.pending
POST   /tenant-vendors/{id}/commission  tenant-vendors.commission

# Vendor addresses (tenant-scoped read-only)
GET    /vendor-addresses                vendor-addresses.index
GET    /vendor-addresses/{id}           vendor-addresses.show

# Vendor payout accounts (tenant-scoped read-only; reference always masked)
GET    /vendor-payout-accounts/         vendor-payout-accounts.index
GET    /vendor-payout-accounts/{id}     vendor-payout-accounts.show
```

### Vendor portal (`api/vendor/v1`, guard `vendor-api`, `vendorPermission:` middleware)
```
# Self-service org profile (vendor_id resolved from auth)
GET    /vendors/me                      vendors.show
PUT    /vendors/me                      vendors.update

# Self-service addresses (vendor-scoped; vendor_id from auth; 404 on cross-vendor)
GET    /vendor-addresses/               vendor-addresses.index
POST   /vendor-addresses/               vendor-addresses.store
PUT    /vendor-addresses/{id}           vendor-addresses.update
DELETE /vendor-addresses/{id}           vendor-addresses.destroy
GET    /vendor-addresses/{id}           vendor-addresses.show

# Self-service documents (index/show/store only; status defaults pending, read-only)
GET    /vendor-documents/               vendor-documents.index
POST   /vendor-documents/               vendor-documents.store        (multipart `path` file)
GET    /vendor-documents/{id}           vendor-documents.show

# Self-service payout accounts (CRUD scoped to own vendor_id; is_verified stripped)
GET    /vendor-payout-accounts/         vendor-payout-accounts.index
POST   /vendor-payout-accounts/         vendor-payout-accounts.store
GET    /vendor-payout-accounts/{id}     vendor-payout-accounts.show
PUT    /vendor-payout-accounts/{id}     vendor-payout-accounts.update
DELETE /vendor-payout-accounts/{id}     vendor-payout-accounts.destroy
```

### User storefront (`api/user/v1`, guard `user-api`, auth-only)
```
GET    /vendors/                        vendors.index            (active vendors only)
GET    /vendors/slug/{slug}             vendors.by-slug
GET    /vendors/{id}                    vendors.show

GET    /vendor-addresses/               vendor-addresses.index   (requires ?vendor_id=)
GET    /vendor-addresses/{id}           vendor-addresses.show
```

---

## Tenant–Vendor Status Machine

```
pending   (1)
  ├── approved   (2)   (admin or tenant admin approves)
  └── rejected   (4)   (admin or tenant admin rejects)

approved  (2)
  └── suspended  (3)   (hides the vendor's catalog on that tenant)

suspended (3)
  ├── approved   (2)   (reactivated)
  └── pending    (1)   (reset)
```

The legal edges are encoded in `TenantVendorStatus::canTransitionTo()` — the single
source of truth. `TenantVendorService::transition()` validates every move against it;
an illegal transition (e.g. re-approving an already-`approved` association, rejecting a
`suspended` one, or a self-transition) throws `InvalidTenantVendorTransitionException`,
which both controllers map to **HTTP 422** (`invalid-transition`). `notes` is persisted
on every status action when supplied.

Both the platform admin (`Admin/TenantVendorController`) and the tenant admin
(`Tenant/TenantVendorController`) can drive the same transitions; the tenant
controller force-scopes every lookup to the authenticated tenant (404 on cross-tenant).

---

## Import / Export

- **Export** — `VendorsExport` (extends `BaseExportFile`); streamed as `.xlsx`.
- **Import** — `VendorsImport` (queued, `ShouldQueue`) + `VendorsImportPreview`
  (synchronous dry-run), both `use` the shared `ProcessesVendorImportRows` trait.
  Rows are matched by `email`/`slug`/`phone`; `override=false` skips duplicates.
  Dispatched via `ImportVendorsJob` (timeout 900s, tries 2, backoff [30,60,120]).

---

## Dependencies

`BaseModule` (shared base layer), `Tenant` (`Tenant` model + `tenant_vendors` FK),
`Area` (soft city/state/country refs on `vendor_addresses`), `Notification` (planned).

---

## Roadmap (NOT yet implemented in this module)

- Vendor multi-tenant workspace switching endpoints (`switch-tenant`, `my-tenants`) —
  the per-request `ResolveVendorTenantMiddleware` and approved-workspace enforcement
  are **implemented** (`030-vendor-audit`); the client-facing tenant-selection
  endpoints are not.
- Catalog/inventory/orders/payouts endpoints (each lives in its own module).
- `BelongsToTenant` global scope (Feature 001) — note the vendor-portal dual-scope is
  already enforced manually via `ResolveVendorTenantMiddleware`, independent of the
  global-scope rollout.
- Events (`VendorApproved`, `VendorSuspended`, …) and listeners.

## Store/Marketplace roadmap integration — 18 November 2026

The canonical commerce policy and versioned subscription entitlements now apply to new sales and capacity writes. Existing servicing and tenant-private records remain available under their existing permissions. See [Subscription and onboarding](subscription.md) for the implemented state machine, quota counts, exception recovery and test-only provider boundary.

## Document expiry and verification (18 November 2026)

Global vendor documents have nullable date-only `expires_on`. The document remains temporally current through the end of that UTC day. No expiry recorded means unknown/not supplied, not a claim of permanent validity. Resources on the existing admin/vendor surfaces expose `expires_on`, `is_expired` and `expires_soon` (next30 calendar days, inclusive); these do not rewrite persisted verification status. Expiry filters `expired`, `expiring`, `undated` are additive on both list surfaces. Tenant dashboards do not receive global compliance files.

Vendor upload always derives its vendor identity and forces Pending, even if an internal caller supplies a status. Only platform reviewers approve/reject. Approval/rejection permissions also apply to `status` supplied through generic create/update routes, preventing a generic-update privilege bypass. Expired evidence cannot be approved through either route. Replacing a file, changing its document type or changing/clearing its expiry resets it to Pending unless the caller explicitly requests a separately authorized reviewed status. An admin cannot move an evidence row to another vendor; create a separate record instead. Review updates lock the document row and validate the combined saved+new state.

Expiry does not automatically suspend vendor organizations or revoke other tenant workspaces. The planned operations queues and review/appeal workflow are described in [marketplace operations decisions](../planning/22-marketplace-operations.md); that later work is not marked delivered by this document change. Focused and full Vendor regression:48 passed127 assertions, including reversible additive migration, UTC boundary, malformed dates, independent verification/expiry, re-review, immutable vendor, pending upload and approval permissions.

## Merchant workspace lifecycle source evidence (development, 19 November 2026)

`MerchantWorkspaceLifecycleReadInterface` reports the original tenant/vendor workspace pair. A global vendor login is not proof of using any tenant workspace. Joins, guarded initial approvals and later status transitions retain module-owned receipts within their actual producer transactions. Bounded batches and finite per-workspace summaries do not truncate a lifetime history at 200 events. Suspension and reapproval do not restart first approval.

Legacy associations and associations with an unproven original baseline are omitted from dated first-approved inception cohorts. Frozen diagnostics expose that missing coverage; a lookup may still show an observed approval with `baseline_proven: false`. An imported approved association carrying a backdated `first_approved_at` is not a new proven approval. Later reapproval or association recreation cannot turn that unknown original history into a new inception. Existing mutable status fields and conventional transition history are not fabricated into historical receipts.

Source reads apply tenant/vendor predicates before limits, retain microsecond clocks and use an exclusive knowledge cutoff. Test classification comes only from trusted `vendor.merchant_lifecycle_source_is_test` configuration. Existing vendor authentication, approved-workspace and permission gates remain required; these internal read ports grant no dashboard access.

Tenant deletion stages only anonymous original workspace baselines in a scoped memory buffer. The public Tenant `MerchantScopeDeleted` event publishes central minimal metadata only after actual SQL success. Normal workspace journals cascade; central metadata and frozen legacy diagnostics have no cascade foreign key or automatic tenant scope. Failed SQL deletion publishes no marker and an outer rollback removes successful-delete markers. A retained known inception with `scope_unavailable: true` preserves the original cohort while leaving lost private evidence unknown, including when regenerating an older cutoff.

See [merchant lifecycle analytics](../planning/35-merchant-lifecycle-analytics.md). Source implementation alone is not dashboard or browser acceptance.
