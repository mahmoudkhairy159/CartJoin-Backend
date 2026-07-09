# Phase 0 Research: TenantAdmin Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain (resolved in Clarifications). This document records the pattern research behind each fix.

## Decision: Add `tenant_id` to `tenant_roles` via a new migration, backfilled by duplicating each referenced role per tenant

- **Rationale**: Per Clarifications, duplicating existing roles per referencing tenant (rather than assigning to a default tenant, or leaving null) is the only backfill strategy that preserves every tenant's current functionality with zero capability loss. The migration must: (1) add `tenant_id` as nullable first, (2) for each distinct `(role_id)` referenced by at least one `TenantAdmin`, create one new `tenant_roles` row per distinct tenant referencing it (copying `permission_type`/`permissions`/translations), (3) repoint each `TenantAdmin.role_id` to its tenant's new copy, (4) make `tenant_id` non-nullable once backfilled, (5) drop/archive any original role rows left with no tenant reference (or leave them — decided at task-writing time as a low-risk detail).
- **Alternatives considered**: Assign all existing roles to one arbitrary "default" tenant (rejected — every other tenant would lose their currently-working role assignments); leave `tenant_id` nullable indefinitely (rejected — this doesn't actually close the isolation gap, it just makes it optional).

## Decision: Add a `tenantId()` filter method to `TenantRoleFilter` and enforce it in the Tenant-guard controller

- **Rationale**: `TenantAdminController`/`TenantRoleController` (Tenant guard) already merge `tenant_id` into the request in the constructor — the missing piece is purely the filter method + the `show()` ownership check, which is a small, mechanical addition once REQ-028-001's column exists. This exactly mirrors how `TenantAdmin`'s own filter/ownership pattern already works correctly.
- **Alternatives considered**: None — this is a direct application of the module's own already-correct pattern (used for `TenantAdmin`) to `TenantRole`, once the schema supports it.

## Decision: Scope `role_id` validation to the acting tenant via `Rule::exists('tenant_roles','id')->where('tenant_id', $tenantId)`

- **Rationale**: This is the exact mechanism `UpdateTenantAdminRequest` already attempts today (just against a column that didn't exist) — REQ-028-001 makes the existing code's intent actually work, requiring no new validation pattern to be invented.
- **Alternatives considered**: None.

## Decision: Bulk import — scope `findExistingTenantAdmin()` by `tenant_id`; treat a foreign-tenant email/username/phone match as "create new," per Clarifications

- **Rationale**: The DB's own composite-unique constraint already permits two tenants to share an email/username/phone — treating a cross-tenant match as "this is a different admin, create a new tenant-scoped record" is the behavior consistent with that existing schema design, not a new invented rule.
- **Alternatives considered**: Reject as a conflict (rejected per Clarifications — would invent a stricter uniqueness rule than the schema itself enforces).

## Decision: Fix `2025_11_25_092107_create_tenant_admin_o_t_ps_table.php`'s `down()` to drop `tenant_admin_o_t_ps`

- **Rationale**: Direct bug fix — `down()` must reverse what `up()` created; it currently references an unrelated table (`admin_o_t_ps`, owned by `Modules/Admin`) by copy-paste error.
- **Alternatives considered**: None.

## Decision: `TenantOtpRepository extends CustomBaseRepository`; `CheckPermission` 401→403 fix

- **Rationale**: Both directly replicate fixes already applied to sibling modules in this rollout (`NotificationRepository` in `specs/024-notification-audit`, `CheckPermission` in `specs/025-admin-audit`) — zero new pattern, high confidence these are safe, mechanical changes.
- **Alternatives considered**: None.

## Confirmed non-issues (documented so they aren't re-flagged in a future audit)

- **`TenantAdmin` account CRUD, ownership checks, envelope, Form Requests, API Resources, filters, enums, ACL/tenant_acl config, soft-removal pattern, queued import/export** — all confirmed compliant, no further research needed.
- **`findByIdentity()`'s global username lookup** — informational only (doesn't leak data to a caller, only used for uniqueness-suffix generation); not remediated in this plan, noted for awareness.
