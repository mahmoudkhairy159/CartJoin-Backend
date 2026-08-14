# [DATA] Platform validation conflicts with per-tenant uniqueness

**Module:** TenantAdmin
**Category:** data
**Severity:** medium
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/TenantAdmin/App/Http/Requests/Admin/TenantAdmin/StoreTenantAdminRequest.php:17-25`
- `Modules/TenantAdmin/App/Http/Requests/Admin/TenantAdmin/UpdateTenantAdminRequest.php:19-27`
- `Modules/TenantAdmin/Database/migrations/2025_02_13_092951_create_tenant_admin_migration.php:38-41`

**Related code:**
- `Modules/TenantAdmin/App/Http/Requests/Tenant/TenantAdmin/StoreTenantAdminRequest.php:24-33`
- `Modules/TenantAdmin/App/Http/Requests/Tenant/TenantAdmin/UpdateTenantAdminRequest.php:23-33`
- `Modules/TenantAdmin/App/Imports/Concerns/ProcessesTenantAdminImportRows.php:272-282`

**Related documentation:**
- `documentation/modules/tenant.md:119-146`
- `.specify/memory/constitution.md`

**Related specs:**
- `specs/028-tenant-admin-audit/spec.md` — REQ-028-005 requires per-tenant identifier uniqueness

## Description

The database, tenant-facing requests, imports, and spec 028 all define tenant-admin username/email/phone uniqueness per tenant. Platform Admin Store still uses global `unique:tenant_admins` rules, and Update applies global uniqueness to email and phone. Legitimate staff creation or editing is rejected when an unrelated tenant already uses the same identifier.

## Evidence

- The migration has three composite unique constraints: `(tenant_id, username)`, `(tenant_id, email)`, and `(tenant_id, phone)`.
- Tenant Store/Update and import rules add `where('tenant_id', $tenantId)`.
- Admin Store uses three unscoped unique rules.
- Admin Update uses unscoped unique rules for email and phone; username validation is commented out entirely.

## Expected behavior

All write surfaces enforce the same database invariant: an identifier may repeat across tenants but not within the selected tenant.

## Actual behavior

The Platform Admin surface invents a stricter global constraint and differs from tenant CRUD/import behavior.

## Why it matters

Platform support cannot create or update valid tenant staff accounts, behavior changes by API surface, and clients receive false 422 conflicts not backed by the schema.

## Root cause

Spec 028 corrected tenant-facing requests and imports but did not migrate the Platform Admin validation rules to the composite uniqueness model.

## Reproduction / Failure scenario

1. Tenant A has staff email `ops@example.test`.
2. As Platform Admin, create staff for tenant B with the same email and otherwise valid data.
3. The database would permit it, but Admin FormRequest returns 422 due to global uniqueness.
4. The equivalent tenant-facing/import workflow permits the record.

## Suggested direction

Scope Admin uniqueness rules to the validated target `tenant_id`, including ignore-ID behavior on update, and restore explicit username validation if username is intended to be mutable.

## Tests required

- Admin create/update allow identifiers already used by another tenant.
- Same-tenant duplicates remain 422.
- Update ignores the current staff ID only inside the target tenant.
- Admin, tenant, and import surfaces share the same matrix.

## Dependencies / Related findings

- [TENANCY-001](TENANCY-001-platform-admin-can-assign-a-foreign-tenant-role.md)

## Recommendation

Fix before release so every API surface matches the declared tenant data model.

## Acceptance criteria

- Admin username/email/phone uniqueness is scoped to the selected tenant.
- Cross-tenant duplicates succeed; same-tenant duplicates fail.
- Update behavior is explicit for all three identifiers.
- Tests cover Admin Store and Update, not only tenant-facing CRUD.

## Review status update

Fixed on 2026-08-14. `StoreTenantAdminRequest` and `UpdateTenantAdminRequest` (Admin surface) now scope `username`/`email`/`phone` uniqueness with `Rule::unique('tenant_admins', ...)->where('tenant_id', $tenantId)` (update also `->ignore($id)`), matching the DB's composite `(tenant_id, column)` constraints and the tenant-facing/import behavior. The previously commented-out `username` rule on Update was restored.

