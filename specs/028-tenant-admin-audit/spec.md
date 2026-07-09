# TenantAdmin Module — Compliance Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Foundation (Tier 2, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 028
> **Module**: `Modules/TenantAdmin/`

## Overview

`TenantAdmin` is the actor-account module for staff logging into a tenant workspace (distinct from `Modules/Tenant`, which owns the business-entity record). Layering, envelope, and the primary `TenantAdmin` account CRUD are confirmed correctly tenant-scoped. However, this audit found the **rollout's most severe tenant-isolation findings so far**: `tenant_roles` has no `tenant_id` column at all — role definitions are global, not per-tenant — cascading into a read leak (any tenant can list/view any other tenant's roles), a validation gap allowing a tenant admin to assign a foreign tenant's role to a new staff account, a broken (SQL-error-throwing) attempt at tenant-scoped validation on update, and a bulk-import path that can silently overwrite another tenant's admin account. These are Critical, not cosmetic, findings.

## Problem / Current State

- **Entities**: `TenantAdmin` (JWT actor, `belongsTo(Tenant::class)`), `TenantRole` (custom RBAC, `permission_type` all/custom + JSON permissions — **no `tenant_id` column**), `TenantAdminAddress` (1:1), `TenantOTP`, `TenantAdminFcmToken`.
- **Layering**: Controller→ServiceInterface→Service→Repository→Model correctly followed. `TenantAdminController` (Tenant guard) correctly derives `tenant_id` from guard context and enforces `requireTenantOwnership()` for show/update/destroy/deactivate, correctly returning 404 (not 403) for cross-tenant attempts.
- **The critical gap is `TenantRole`**: the migration (`2025_02_12_095025_create_tenant_admin_roles_migration.php:14-23`) has no `tenant_id` column, and the model has no `tenant()` relation. This means:
  - Tenant-guard `TenantRoleController::index/listDropdown/getAllWithoutPagination` (`:44-99`) merges a `tenant_id` into the request (`:35-36`) that is **never actually consumed** by `TenantRoleFilter` (no `tenantId()` filter method exists) — every tenant can browse every other tenant's role catalog.
  - `TenantRoleController::show` (`:101-116`) has no ownership check on the role itself — only the nested `tenantAdmins` relation is filtered — so `GET /tenant-roles/{any-id}` works cross-tenant.
  - `StoreTenantAdminRequest`/import validate `role_id` against `Rule::exists('tenant_roles','id')` platform-wide, with no tenant constraint — a tenant admin can assign a foreign tenant's role to a new staff account.
  - `UpdateTenantAdminRequest` **attempts** a tenant-scoped `role_id` check via `->where('tenant_id', ...)` but `tenant_roles` has no such column — this throws a SQL error on any update payload containing `role_id`, rather than silently failing to isolate.
- **Bulk import cross-tenant mutation**: `ProcessesTenantAdminImportRows::findExistingTenantAdmin()` (`:286-302`) matches by email/username/phone with no `tenant_id` filter, even though `tenant_admins` uniqueness is composite per-tenant (two tenants can legitimately share an email). An import run by tenant A can match and **update** tenant B's admin record (`updateTenantAdmin()`, `:328-337`), mutating `role_id`/`is_active`/`blocked`/password with no ownership check.
- **Email/phone/username uniqueness validation is stricter than the DB**: `StoreTenantAdminRequest`/`UpdateTenantAdminRequest` validate `unique:tenant_admins,email` (global) while the migration defines composite `(tenant_id, email)` uniques (per-tenant) — legitimate new admins get incorrectly rejected if their email/phone/username happens to match an unrelated admin in a different tenant.
- **Migration `down()` bug**: `2025_11_25_092107_create_tenant_admin_o_t_ps_table.php:29` drops `admin_o_t_ps` (the Admin module's table) instead of `tenant_admin_o_t_ps` — rollback doesn't reverse this migration and could corrupt an unrelated table's rollback state.
- **Zero test coverage**; module absent from `phpunit.xml`.
- Everything else (envelope, Form Requests, API Resources, filters, enums, ACL/tenant_acl config, route naming, soft-removal pattern, queued import/export) confirmed compliant — see "What's Correct."

## Outcome

`TenantRole` becomes genuinely tenant-scoped end to end (schema, filtering, show, and role-assignment validation); the bulk-import cross-tenant mutation path is closed; uniqueness validation matches the DB's per-tenant model; the migration `down()` bug is fixed; and baseline test coverage is established — zero behavior regression for the already-correct `TenantAdmin` account CRUD and ownership-checked endpoints.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Full TenantAdmin + TenantRole CRUD across all tenants | Cross-tenant (platform-wide, by design) |
| Tenant Admin | `tenant-api` | Manage own tenant's staff accounts; view (currently: all tenants') roles | Should be own tenant only |

## User Stories

- As a **Tenant Admin**, I want **role browsing, viewing, and role-assignment to only ever show/accept my own tenant's roles**, so that I can't see or use another business's role definitions.
- As a **Tenant Admin**, I want **bulk-importing my staff to never modify another tenant's admin account**, so that a routine import can't silently corrupt someone else's data.
- As a **maintainer**, I want **email/phone/username uniqueness validation to match the database's per-tenant uniqueness rule**, so that legitimate new admins aren't incorrectly rejected.
- As a **maintainer**, I want **the OTP migration's `down()` to drop the correct table**, so that rollback doesn't corrupt an unrelated module's table.

## Functional Requirements

### Tenant Role Isolation (Critical)

**REQ-028-001**: `tenant_roles` must have a `tenant_id` column (foreign key to `tenants`, cascade delete), and every existing role row must be backfilled to a determinable owning tenant (or handled per a migration strategy decided in Clarifications if backfill data is ambiguous).
- Acceptance: `tenant_roles` schema includes `tenant_id`; `TenantRole` model has a `tenant()` relation.

**REQ-028-002**: Tenant-guard role list/dropdown/show endpoints must only return roles belonging to the authenticated tenant; a role ID belonging to another tenant must 404 on `show`.
- Acceptance: `GET /tenant-roles`, `/tenant-roles/list-dropdown`, `/tenant-roles/{id}` for another tenant's role return an empty list / 404 respectively, never that tenant's role data.

**REQ-028-003**: Assigning a `role_id` to a TenantAdmin (via store, update, or bulk import) must validate that the role belongs to the acting tenant.
- Acceptance: Submitting a foreign tenant's `role_id` on create/update/import is rejected with a validation error, not silently accepted or a SQL error.

### Bulk Import Tenant Safety

**REQ-028-004**: Bulk import's existing-record match (`findExistingTenantAdmin()`) must only match within the importing tenant's own admins.
- Acceptance: Importing a row whose email/username/phone matches a different tenant's admin creates a new record scoped to the importing tenant (or is rejected as a conflict), and never mutates the other tenant's existing record.

### Uniqueness Validation Correction

**REQ-028-005**: `StoreTenantAdminRequest`/`UpdateTenantAdminRequest` must validate email/phone/username uniqueness scoped to the acting tenant, matching the database's composite `(tenant_id, email/phone/username)` unique constraints.
- Acceptance: Two different tenants can each have a staff admin sharing the same email/phone/username; a duplicate within the same tenant is still rejected.

### Migration Correctness

**REQ-028-006**: `2025_11_25_092107_create_tenant_admin_o_t_ps_table.php`'s `down()` must drop `tenant_admin_o_t_ps`, not `admin_o_t_ps`.
- Acceptance: Rolling back this migration removes `tenant_admin_o_t_ps` and leaves `admin_o_t_ps` untouched.

### Defense-in-Depth Hardening (Medium)

**REQ-028-007**: `TenantAdminService`'s update/delete/toggle/restore methods should verify tenant ownership themselves (or accept an already-scoped Repository query), not rely solely on the calling Controller having checked first.
- Acceptance: Calling these Service methods directly with a cross-tenant ID (bypassing the Controller's existing check) still fails to affect another tenant's record.

**REQ-028-008**: `TenantOtpRepository` must extend `CustomBaseRepository` (matching `TenantAdminRepository`/`TenantRoleRepository` in the same module) instead of the raw Prettus `BaseRepository`.
- Acceptance: Class declaration shows `extends CustomBaseRepository`; existing OTP methods behave identically.

**REQ-028-009**: `CheckPermission` middleware must return HTTP 403 with a matching `statusCode: 403` body (same fix pattern as the already-audited `Modules/Admin` sibling, `specs/025-admin-audit` REQ-025-001).
- Acceptance: Permission-denied responses return HTTP 403 with a body `statusCode: 403`.

### Test Coverage & Consistency

**REQ-028-010**: The TenantAdmin module must have a `Modules/TenantAdmin/tests/Feature` suite registered in `phpunit.xml`, covering: TenantAdmin CRUD (both guards), TenantRole tenant-scoping (verifying REQ-028-002), role-assignment cross-tenant rejection (verifying REQ-028-003), and import tenant-safety (verifying REQ-028-004).
- Acceptance: `php artisan test Modules/TenantAdmin` runs and passes.

**REQ-028-011**: The 22 identified files missing `declare(strict_types=1)` must be updated.
- Acceptance: No `.php` file under `Modules/TenantAdmin/` lacks the declaration.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| `tenant_roles` has no `tenant_id` column — roles are global (`2025_02_12_095025_create_tenant_admin_roles_migration.php:14-23`) | Constitution Principle I | Critical |
| Tenant-guard role list/dropdown apply no tenant filter (`Tenant/TenantRoleController.php:44-99`, merged `tenant_id` never consumed by `TenantRoleFilter`) | Constitution Principle I | Critical |
| Tenant-guard `show` exposes any tenant's role record (`Tenant/TenantRoleController.php:101-116`) | Constitution Principle I | Critical |
| `role_id` validated platform-wide on store/import, allowing foreign-tenant role assignment (`StoreTenantAdminRequest.php:21`, `ProcessesTenantAdminImportRows.php:236`) | Constitution Principle I | Critical |
| `UpdateTenantAdminRequest`'s tenant-scoped `role_id` check references a nonexistent column, throwing a SQL error (`UpdateTenantAdminRequest.php:23`) | Constitution Principle I + runtime correctness | Critical |
| Bulk import matches existing admins with no tenant filter, can mutate another tenant's record (`ProcessesTenantAdminImportRows.php:286-302,328-337`) | Constitution Principle I | Critical |
| Email/phone/username uniqueness validated globally vs. DB's per-tenant composite unique (`Store/UpdateTenantAdminRequest.php`) | Business-rule/DB mismatch | High |
| OTP migration `down()` drops the wrong table (`2025_11_25_092107_create_tenant_admin_o_t_ps_table.php:29`) | Constitution Principle V | High |
| Zero test coverage; module absent from `phpunit.xml` | Constitution Principle VII | High |
| `TenantAdminService` mutation methods have no built-in ownership check (relies on caller) | Defense-in-depth, Principle I spirit | Medium |
| `TenantOtpRepository` doesn't extend `CustomBaseRepository` | Constitution Principle II | Medium |
| `CheckPermission` 401/403 body mismatch (same pattern as `Modules/Admin`, already fixed there) | Response envelope convention | Medium |
| `findByIdentity()` (username generation) queries globally, inconsistent with per-tenant uniqueness model | Consistency, low impact (informational only) | Low |
| 22 files missing `declare(strict_types=1)` | CLAUDE.md Conventions | Low |
| No dedicated `documentation/modules/tenant-admin.md`; folded into `tenant.md` with a stale "auto-scoping via stancl/tenancy" claim | Documentation accuracy | Low |
| Tenant-guard role routes named `roles.*` while URL/admin-guard use `tenant-roles` | Route naming consistency | Low |

## Success Criteria

- No tenant can list, view, or assign a role belonging to a different tenant.
- Bulk import never mutates another tenant's TenantAdmin record.
- Email/phone/username validation matches the database's per-tenant uniqueness model — no false-positive rejections across tenants.
- The OTP migration's rollback drops the correct table.
- `php artisan test Modules/TenantAdmin` exists and passes.
- No behavior change to any already-working TenantAdmin CRUD, profile, address, FCM-token, or deactivate/restore flow.

## Tenant Isolation Rules

- `tenant_id` for TenantAdmin accounts is already correctly resolved from guard context (`Auth::guard('tenant-api')->user()->tenant_id`), never the request body — this is correct and unchanged.
- `TenantRole` currently has **no** tenant scoping at all (Critical gap) — REQ-028-001/002/003 introduce it.
- Cross-tenant access to a role or admin record must return 404, matching the pattern already correctly used for `TenantAdmin` account access.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| TenantAdmin (`tenant_admins`) | Staff account for a tenant workspace | Yes (correct today) |
| TenantRole (`tenant_roles`) | Custom RBAC role | **No today — Critical gap, fixed by this spec** |
| TenantAdminAddress | 1:1 address | Yes (via tenant admin) |
| TenantOTP | OTP for tenant admin password reset | Yes (via tenant admin) |

## Reference Modules

- `Modules/Admin` (specs/025-admin-audit) — structural sibling (actor account + Role/RBAC for its own scope); its `CheckPermission` fix (REQ-025-001) is the exact pattern to replicate here (REQ-028-009).
- `Modules/Tenant` (specs/027-tenant-audit) — the business-entity module TenantAdmin accounts belong to; its `ResolvesTenantContext`/Repository-centralized tenant-filtering pattern is the reference for REQ-028-002/007.

## Documentation Sources

- `documentation/modules/tenant.md` (TenantAdmin folded in here; contains the stale auto-scoping claim)
- `documentation/business-requirements/tenant-admin.md`, `documentation/workflows/tenant-management.md`
- `documentation/business-rules.md`, `documentation/api-reference.md`, `documentation/multitenancy.md`, `documentation/ai-context.md`
- `.specify/memory/constitution.md` (Principle I)

## Edge Cases

- How should existing `tenant_roles` rows be backfilled with a `tenant_id` once the column is added (REQ-028-001), given roles are currently unpartitioned? → Resolved in Clarifications.
- What happens to a bulk-import row that matches a different tenant's admin by email once REQ-028-004 lands — is it silently created as a new record for the importing tenant, or rejected as a conflict? → Resolved in Clarifications.

## Assumptions

- REQ-028-005's uniqueness fix does not change the DB schema (composite uniques already exist) — only the FormRequest validation rules.
- REQ-028-007 is a hardening measure, not a fix to an exploitable-today path (the current Controller-level check does work correctly) — included to prevent a future regression, not because a live vulnerability exists in the current call sites.

## Dependencies

- **Requires**: Admin (025), Auth (026), Tenant (027) — all audited earlier this tier; TenantAdmin's account model depends on Tenant's resolution mechanism and Auth's login flows.
- **Enables**: Vendor (030), VendorAdmin (031), User (029) — later Tier 2 audits should check whether any similar "shared, unpartitioned role/permission table" pattern exists in their modules, given this precedent.

## Out of Scope

- No introduction of `stancl/tenancy` — same reasoning as `specs/027-tenant-audit`.
- No redesign of the RBAC permission-array model itself — only its missing tenant partition.
- No change to `TenantAdmin` account CRUD's already-correct ownership-checked behavior.

## Clarifications

### Session 2026-07-07

- Q: REQ-028-001 requires backfilling `tenant_id` onto existing `tenant_roles` rows once the column is added — but roles are currently unpartitioned (shared across all tenants), so there's no way to determine which tenant a pre-existing role "belongs to" from the data alone. Should the migration (a) duplicate each existing role once per tenant that currently has a `TenantAdmin` referencing it, (b) assign all existing roles to a single "default" tenant and let each tenant recreate their own, or (c) leave existing rows with a null `tenant_id` and require manual data cleanup? → A: (a) Duplicate each referenced role per tenant that uses it, then repoint each `TenantAdmin.role_id` to its tenant's new copy. Rationale: this is the only option that doesn't silently take away an existing capability from any tenant (option b) or leave the system in a broken, half-migrated state requiring manual intervention before the fix even takes effect (option c). Since `permission_type`/`permissions` are just data on the role row, duplicating is a safe, mechanical migration step, consistent with "zero behavior regression" — no tenant loses functionality, they just each get their own now-independent copy going forward.
- Q: REQ-028-004 — when a bulk import row's email/username/phone matches a different tenant's existing admin, should it be treated as a new record for the importing tenant (allowed, since uniqueness is legitimately per-tenant) or rejected as a conflict requiring the importing tenant to pick a different identifier? → A: Treat it as a new record scoped to the importing tenant (create, not update or reject) — since the DB's own composite-unique constraint already permits two tenants to share an email/username/phone, this is the behavior the schema was designed to support; rejecting it would be inventing a stricter rule than the data model itself enforces (Principle III — don't invent a new constraint beyond what's already decided at the schema level).

## Notes

- Two backfill/behavior design decisions (role duplication strategy, import-conflict handling) were resolved above by deferring to the existing schema's own design intent (composite per-tenant uniqueness) and by avoiding capability loss during migration. All other requirements are directly determined by comparing code to the constitution's Principle I and to the DB schema itself.
