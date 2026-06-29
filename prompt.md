# Vendor Module — Feature Gap Analysis & Implementation Plan

## Context

This is a **Laravel 12 modular monolith** multitenant e-commerce marketplace.
Read these files **before planning**:

- `documentation/modules/vendor.md` — authoritative spec for the Vendor module
- `Modules/Vendor/` — full module directory tree

Key architecture invariants (non-negotiable):
- **Three JWT guards**: `admin-api`, `tenant-api`, `vendor-api`. Never mix them.
- **Tenant isolation**: `tenant_id` comes from auth context, never from the request body. Cross-tenant access returns **404, not 403**.
- **Vendor isolation**: all `vendor-api` queries are force-scoped to `Auth::guard('vendor-api')->user()->vendor_id`. Cross-vendor access returns **404**.
- **Layering**: `Controller → ServiceInterface → Service → Repository → Model`. No business logic in controllers.
- All controllers use `ApiResponseTrait`. All input goes through Form Request classes. All output goes through API Resource classes.
- Repositories extend `CustomBaseRepository` (Prettus-based). Filters use `tucker-eric/eloquentfilter`.

---

## Your Task

Analyze the Vendor module and produce a **detailed implementation plan** for the three feature flows listed below. Do not write code yet — produce a plan that covers every layer that needs to be created or modified.

For each feature, use this analysis structure:

1. **Current state** — what already exists (models, filters, migrations, contracts, services, repositories, controllers, requests, resources, routes, ACL)
2. **Gaps identified** — exactly which files are missing and why
3. **Implementation plan** — ordered list of files to create/modify, with the surface (Admin / Vendor / Tenant / User) and a one-line description of each file's responsibility
4. **ACL permissions** — which new permission keys to add to `config/acl.php` and at what sort index
5. **Service provider** — which new bindings to add to `VendorServiceProvider::registerServices()`
6. **Route registrations** — which routes to add to which route files (`admin-api.php`, `vendor-api.php`, `tenant-api.php`)
7. **Edge cases & constraints** — scoping rules, status guard-rails, file upload handling, unique constraints

---

## Feature 1 — `vendor_documents`

The `vendor_documents` table and `VendorDocument` model (with `UploadFileTrait`) already exist.
The `VendorDocumentFilter` exists.
The migration exists at `Database/migrations/2026_06_20_040700_create_vendor_documents_table.php`.

**Schema reminder:**
```
vendor_documents: id, vendor_id (FK→vendors cascade), type (varchar), path (varchar), status (enum: pending|approved|rejected, default pending), timestamps
```

Plan the full feature flow for these surfaces:
- **Admin (`admin-api` guard, `permission:` middleware)**: full CRUD + document status transitions (`approve`, `reject`). Admin can manage documents for any vendor.
- **Vendor portal (`vendor-api` guard, `vendorPermission:` middleware)**: vendor can upload new documents and read their own documents (vendor_id force-scoped from auth). Vendor cannot change `status` — only admin can approve/reject.

Constraints:
- `type` should be validated against allowed document types (identify reasonable types: e.g. trade_license, tax_certificate, bank_statement, identity_document, other).
- `path` is uploaded via `UploadFileTrait` to `VendorDocument::FILES_DIRECTORY = 'vendor-documents'`.
- A vendor cannot see another vendor's documents (404 on cross-vendor from `vendor-api`).
- `status` transitions: `pending → approved`, `pending → rejected` (admin-only actions).

---

## Feature 2 — `vendor_payout_accounts`

The `vendor_payout_accounts` table and `VendorPayoutAccount` model already exist.
The `VendorPayoutAccountFilter` exists.
The migration exists at `Database/migrations/2026_06_20_040800_create_vendor_payout_accounts_table.php`.

**Schema reminder:**
```
vendor_payout_accounts: id, vendor_id (FK→vendors cascade), tenant_id (FK→tenants cascade), provider (varchar), external_account_reference (text), is_verified (tinyint unsigned, default 0), timestamps
UNIQUE: (vendor_id, tenant_id)
INDEX: tenant_id
```

Plan the full feature flow for these surfaces:
- **Admin (`admin-api` guard, `permission:` middleware)**: full CRUD + `verify` / `unverify` toggle for `is_verified`. Admin can see and manage all payout accounts.
- **Vendor portal (`vendor-api` guard, `vendorPermission:` middleware)**: vendor can create/read/update/delete their own payout accounts per tenant. `vendor_id` is always resolved from auth — never from the request. The `is_verified` flag is read-only for vendors.
- **Tenant surface (`tenant-api` guard, `tenantPermission:` middleware)**: tenant admin can read payout accounts scoped to their `tenant_id` (read-only, for settlement reference).

Constraints:
- Unique `(vendor_id, tenant_id)` — a vendor can only have one payout account per tenant. Handle the unique violation gracefully (422 with a clear message).
- `external_account_reference` may contain sensitive data — consider whether it should be hidden/masked in list responses.
- `is_verified` can only be set by an admin; vendor requests must strip this field.

---

## Feature 3 — `TenantVendor` (audit & complete)

The full service-layer stack for TenantVendor already exists:
- `TenantVendorServiceInterface` + `TenantVendorService`
- `TenantVendorRepository`
- `Admin/TenantVendorController` and `Tenant/TenantVendorController`
- Resources: `Admin/TenantVendor/TenantVendorResource|Collection`, `Tenant/TenantVendor/TenantVendorResource|Collection`
- Routes in `admin-api.php` and `tenant-api.php`
- ACL in `config/acl.php`

**Audit the following and identify any gaps:**

1. **Status machine completeness** — The documented transitions are:
   - `pending → approved` (via `approve`)
   - `pending → rejected` (via `reject`)
   - `approved → suspended` (via `suspend`)
   - `suspended → approved` (via re-approve)
   - `suspended → pending` (via `pending` / `markPending`)
   - Check: does `TenantVendorService` guard against invalid transitions (e.g. approving an already-approved record)? If not, flag it.

2. **ACL gap** — The `markPending` route exists (`POST /{id}/pending`) on both admin and tenant surfaces, but `tenant-vendors.pending` is **missing** from `config/acl.php`. Confirm and plan the fix.

3. **Tenant surface scoping** — Verify that `Tenant/TenantVendorController` force-scopes every lookup to `Auth::guard('tenant-api')->user()->tenant_id`. The documented rule: cross-tenant → 404.

4. **Commission update** — Verify `updateCommission` validates that `commission_percentage` is a decimal in `[0, 100]` range with at most 2 decimal places, and that the `TenantVendorService::updateCommission()` method handles the update atomically.

5. **`notes` field** — The `tenant_vendors` table has a `notes` column. Verify it is included in the store/update requests and resources, or explicitly flag if it should be admin-only.

6. **Missing `store` endpoint** — The current routes have no `POST /tenant-vendors` to create a new association. Based on the business model, should a platform admin be able to manually create a `tenant_vendor` record (i.e. onboard a vendor onto a tenant)? Plan whether this endpoint is needed and if so, which surface owns it.

---

## Output Format

For each feature, produce:

```
## Feature N — <name>

### Current State
<table or bullet list of what exists>

### Gaps
<bullet list of missing files/concerns>

### Files to Create / Modify
<ordered list: path | surface | purpose>

### ACL Changes (config/acl.php)
<new permission keys and sort order>

### Service Provider Changes
<new bind() calls>

### Route Changes
<route method + URI + controller method + route name, per route file>

### Edge Cases & Constraints
<bullet list>
```

Be precise, be exhaustive, and flag any ambiguity as a question rather than assuming.
