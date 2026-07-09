# Phase 1 Data Model: VendorAdmin Module — Compliance Audit

## Schema Change

| Table | Before | After |
|---|---|---|
| `vendor_roles` | No `vendor_id` column | `vendor_id` (FK → `vendors.id`, cascade delete, indexed), non-nullable after backfill |

## Backfill Data Migration

1. For each distinct `role_id` referenced by at least one `VendorAdmin`, find every distinct `vendor_id` that uses it.
2. For each such vendor, create a new `vendor_roles` row: same `permission_type`/`permissions`, now with `vendor_id` set to that vendor.
3. Update every `VendorAdmin.role_id` that referenced the original shared role to point at its vendor's new copy.
4. Original unpartitioned rows become orphaned (no remaining `VendorAdmin` referencing them) — safe to leave or delete, task-level decision.

## Existing Entities (otherwise unchanged)

| Entity | Table | Key Fields | Scoped? |
|--------|-------|-----------|----------------|
| VendorAdmin | `vendor_admins` | vendor_id (FK), role_id (FK), no tenant_id column | Vendor-scoped (correct); tenant dimension resolved via shared middleware, not a column |
| VendorRole | `vendor_roles` | **vendor_id (FK) — NEW**, permission_type, permissions (JSON) | Vendor-scoped (after this plan) |
| VendorAdminAddress, VendorAdminProfile | 1:1 satellite | vendor_admin_id (FK) | Via admin |
| VendorAdminOtp, VendorAdminInvite | Lifecycle records | vendor_admin_id (FK) | Via admin |

## Code-Level Changes (not schema)

| Class | Before | After |
|---|---|---|
| `VendorRole` model | No `vendor_id` fillable, no `vendor()` relation | Both added |
| `VendorRoleFilter` | No `vendorId()` method | Added, consumed by `Vendor/VendorRoleController` |
| `Vendor/VendorRoleController::index/listDropdown/show` | No vendor filter | Filters by acting vendor; `show()` 404s for a foreign-vendor role |
| `Vendor/*Controller` (vendor-api route group) | No tenant-workspace resolution | Consumes the shared `ResolveVendorTenantMiddleware` (from `specs/030-vendor-audit`) |
| `CheckPermission` | HTTP 401 + body `statusCode: 403`, no strict_types | HTTP 403 + body `statusCode: 403`; `declare(strict_types=1);` added |
| `VendorAdminService::deleteOne()`/`destroy()` | `$model->delete()` (hard delete) | Routes through `VendorAdminRepository::deleteAccount()` (soft, `deleted_by_user_at`) |
| `VendorAdminService::restoreVendorAdminAccount()` | Only sets `is_active=1` | Also calls `VendorAdminRepository::restoreAccount()` to clear `deleted_by_user_at` |

## State Transitions

None new — role assignment remains a simple foreign-key reference; only its vendor-partitioning changes. Account lifecycle gains a genuinely reversible soft-delete/restore cycle (previously the delete side was irreversible via the admin path).
