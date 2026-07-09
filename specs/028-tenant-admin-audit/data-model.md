# Phase 1 Data Model: TenantAdmin Module — Compliance Audit

## Schema Change

| Table | Before | After |
|---|---|---|
| `tenant_roles` | No `tenant_id` column | `tenant_id` (unsignedBigInteger, FK → `tenants.id`, cascade delete, indexed), non-nullable after backfill |

## Backfill Data Migration (part of the same migration file or a follow-up data migration, per task breakdown)

1. For each distinct `role_id` referenced by at least one `TenantAdmin`, find every distinct `tenant_id` (via the referencing `TenantAdmin` rows) that uses it.
2. For each such tenant, create a new `tenant_roles` row: same `permission_type`, `permissions`, and translated `name`/description, now with `tenant_id` set to that tenant.
3. Update every `TenantAdmin.role_id` that referenced the original shared role to point at its tenant's new copy.
4. Once every reference is repointed, the original unpartitioned rows have no remaining `TenantAdmin` referencing them — safe to leave in place (harmless, orphaned) or delete (task-level decision, low risk either way since nothing references them anymore).

## Existing Entities (otherwise unchanged)

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| TenantAdmin | `tenant_admins` | tenant_id (FK), role_id (FK), composite unique (tenant_id, email/phone/username) | Yes (already correct) |
| TenantRole | `tenant_roles` | **tenant_id (FK) — NEW**, permission_type, permissions (JSON) | Yes (after this plan) |
| TenantAdminAddress | `tenant_admin_addresses` | tenant_admin_id (FK) | Yes (via admin) |
| TenantOTP | `tenant_admin_o_t_ps` | tenant_admin_id (FK) | Yes (via admin) |

## Code-Level Changes (not schema)

| Class | Before | After |
|---|---|---|
| `TenantRole` model | No `tenant_id` fillable, no `tenant()` relation | Both added |
| `TenantRoleFilter` | No `tenantId()` method | Added, consumed by `Tenant/TenantRoleController` |
| `Tenant/TenantRoleController::index/listDropdown/getAllWithoutPagination/show` | No tenant filter | Filters by acting tenant; `show()` 404s for a foreign-tenant role |
| `Store/UpdateTenantAdminRequest` | `role_id` validated platform-wide; email/phone/username validated globally unique | `role_id` scoped via `where('tenant_id', ...)`; email/phone/username scoped to `(tenant_id, ...)` matching the DB composite unique |
| `ProcessesTenantAdminImportRows::findExistingTenantAdmin()` | No tenant filter | Filtered by `tenant_id`; cross-tenant match creates a new record instead of updating the other tenant's |
| `2025_11_25_092107_create_tenant_admin_o_t_ps_table.php` | `down()` drops `admin_o_t_ps` | `down()` drops `tenant_admin_o_t_ps` |
| `TenantAdminService` update/delete/toggle/restore | Relies on caller's ownership check | Verifies ownership itself (or accepts a pre-scoped Repository query) |
| `TenantOtpRepository` | `extends BaseRepository` (raw Prettus) | `extends CustomBaseRepository` |
| `CheckPermission` | HTTP 401 + body `statusCode: 403` | HTTP 403 + body `statusCode: 403` |

## State Transitions

None new — role assignment remains a simple foreign-key reference; only its tenant-partitioning changes.
