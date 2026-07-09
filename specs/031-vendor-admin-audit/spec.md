# VendorAdmin Module — Compliance Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Foundation (Tier 2, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 031
> **Module**: `Modules/VendorAdmin/`

## Overview

`VendorAdmin` is the actor-account module for vendor-portal staff (`vendor-api` guard), structurally analogous to `TenantAdmin`. Layering, response envelope (mostly), Form Requests, and vendor-identity scoping (never trusting `vendor_id` from the body, 404-not-403 on cross-vendor access) are confirmed correct. However, this audit found the **same two Critical patterns already confirmed in this tier's sibling audits**: (1) the `vendor-api` guard has no tenant-workspace dual-scoping at all — the exact gap already found in `specs/030-vendor-audit` for `Modules/Vendor`, now confirmed to extend to the account layer too, since `vendor_admins` itself has no `tenant_id` column; and (2) `vendor_roles` has no `vendor_id` column — global, unpartitioned roles, the same pattern as `specs/028-tenant-admin-audit`'s `tenant_roles` finding, though here the vendor-portal side is at least read-only (mitigating but not closing the gap).

## Problem / Current State

- **Entities**: `VendorAdmin` (JWT actor, staff account — no `tenant_id` column), `VendorRole` (RBAC, **no `vendor_id` column** — global across all vendors), `VendorAdminOtp`, `VendorAdminInvite`, `VendorAdminProfile` (1:1), `VendorAdminAddress` (1:1).
- **Dual-scoping gap (Critical, mirrors `specs/030-vendor-audit`)**: `Vendor/VendorAdminController.php:36-45` resolves only `Auth::guard('vendor-api')->user()?->vendor_id`, no tenant context anywhere — no `X-Tenant-ID` read, no `tenant_vendors.status=approved` check, no `ResolveVendorTenantMiddleware` (confirmed not to exist anywhere in the codebase, including after `030-vendor-audit`'s fix — this module needs its own consuming logic). Since a vendor can be approved onto multiple tenants (`documentation/business-requirements/vendor-admin.md`'s "Vendor Workspace Selection" workflow), this is a live cross-tenant exposure risk for any vendor-portal endpoint gated only by `vendor_id`.
- **`vendor_roles` has no `vendor_id` column (Critical)**: confirmed via `2026_06_20_040150_create_vendor_roles_table.php:11-19` and `VendorRole.php:22-29`. The Vendor-portal role controller's own docblock self-documents this as a known, accepted-in-place design gap ("Vendor roles are global (not scoped per vendor in the schema)") — but it still violates the isolation principle. Practical impact is partially mitigated: the vendor-portal role controller is read-only (index/listDropdown/show, no mutation), so a vendor admin can view/select any vendor's role but not alter it; the Admin-surface full-CRUD is within Platform Admin's legitimate global authority.
- **`CheckPermission` middleware bug**: HTTP 401 returned with body `statusCode: 403` (`Modules/VendorAdmin/App/Http/Middleware/CheckPermission.php:23-28`) — the same pattern already fixed in `specs/025-admin-audit` (Admin) and flagged in `specs/028-tenant-admin-audit` (TenantAdmin).
- **Hard-delete vs. soft-restore inconsistency**: admin/vendor-portal `destroy` actions hard-delete `vendor_admins` (`VendorAdminService::deleteOne()` → `$model->delete()`, no `SoftDeletes` trait), while `Modules/Auth`'s self-service account-deletion path correctly uses the constitution's preferred `deleted_by_user_at` soft-removal pattern via `VendorAdminRepository::deleteAccount()`. The two delete paths are inconsistent with each other.
- **`restoreVendorAdminAccount` bug**: only sets `is_active=1`, never clears `deleted_by_user_at` — the correct `VendorAdminRepository::restoreAccount()` method (which does clear it) exists but is unused/dead code.
- **Zero test coverage**; module absent from `phpunit.xml`.
- **`vendor_acl.php` permission catalog gap**: no `vendor-documents.*`/`vendor-payout-accounts.*` keys (same gap flagged for `Modules/Vendor` in `specs/030-vendor-audit`), and no `vendor-roles.create/update/destroy` keys (arguably correct given the global-role design, but worth reconciling explicitly).
- **Layering, Form Requests, response envelope elsewhere, vendor-identity scoping, filters, API Resources, strict_types (except `CheckPermission.php`), password hashing, queued import/export, migrations' `down()`, route naming** — all confirmed compliant.

## Outcome

Vendor-portal endpoints enforce the same dual-scope middleware introduced in `specs/030-vendor-audit` for `Modules/Vendor`; `vendor_roles` gains a `vendor_id` column with a duplicate-per-vendor backfill (mirroring `specs/028-tenant-admin-audit`'s resolution for `tenant_roles`); the `CheckPermission` 401/403 bug is fixed; the two delete/restore inconsistencies are resolved; `vendor_acl.php` gains the missing keys; baseline test coverage is established.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Full VendorAdmin + VendorRole CRUD | Cross-vendor (platform-wide, by design) |
| Vendor Admin | `vendor-api` | Manage own vendor's staff accounts; view (currently: all vendors') roles | Should be dual-scoped: own vendor AND approved tenant workspace |

## User Stories

- As a **Vendor Admin**, I want **staff-account and role visibility to be scoped to both my vendor and my active, approved tenant workspace**, so that my actions can't leak or affect data outside that boundary.
- As a **maintainer**, I want **`vendor_roles` to be vendor-scoped**, so that role definitions and assignments can't be viewed across unrelated vendor organizations.
- As a **maintainer**, I want **admin-initiated staff deletion to use the same soft-removal pattern as self-service deletion**, so that audit trails and FK integrity aren't broken by an inconsistent hard-delete path.
- As a **maintainer**, I want **the restore-account endpoint to actually clear the soft-delete marker**, so that a restored account is genuinely restored, not just reactivated.

## Functional Requirements

### Vendor-Portal Dual-Scoping (Critical)

**REQ-031-001**: `vendor-api` requests in this module must use the same `ResolveVendorTenantMiddleware` introduced in `specs/030-vendor-audit` (or an equivalent shared resolution mechanism), validating `X-Tenant-ID` against an approved `tenant_vendors` relationship before any VendorAdmin/VendorRole data is touched.
- Acceptance: A vendor-portal request with a missing, invalid, or non-approved `X-Tenant-ID` is rejected (404) before reaching the controller.

### Vendor Role Isolation (Critical)

**REQ-031-002**: `vendor_roles` must have a `vendor_id` column (FK to `vendors`, cascade delete), backfilled by duplicating each referenced role per vendor that uses it (mirroring the exact strategy used for `tenant_roles` in `specs/028-tenant-admin-audit`), with every `VendorAdmin.role_id` repointed to its vendor's new copy.
- Acceptance: `vendor_roles` schema includes `vendor_id`; every pre-existing `VendorAdmin.role_id` resolves post-migration to a role with identical `permission_type`/`permissions`, now owned by that admin's vendor.

**REQ-031-003**: Vendor-portal role list/dropdown/show must only return roles belonging to the acting vendor; a role ID belonging to another vendor must 404 on `show`.
- Acceptance: A vendor admin cannot list, view, or (on the Admin surface, if later exposed to vendor-scoped assignment) assign another vendor's role.

### Middleware and Delete Consistency

**REQ-031-004**: `CheckPermission` middleware must return HTTP 403 with a matching `statusCode: 403` body.
- Acceptance: Permission-denied responses return HTTP 403 with body `statusCode: 403`.

**REQ-031-005**: Admin/vendor-portal `destroy` actions on `VendorAdmin` must use the same `deleted_by_user_at` soft-removal pattern already correctly implemented in `VendorAdminRepository::deleteAccount()`, instead of a hard delete.
- Acceptance: Deleting a staff account via any surface sets `deleted_by_user_at`, does not remove the row; existing FK references remain valid.

**REQ-031-006**: `restoreVendorAdminAccount` must clear `deleted_by_user_at` (using the existing, currently-unused `VendorAdminRepository::restoreAccount()` method) in addition to setting `is_active=1`.
- Acceptance: Restoring an account clears both `deleted_by_user_at` and reactivates `is_active`.

### ACL Catalog Completeness

**REQ-031-007**: `Modules/VendorAdmin/config/vendor_acl.php` must gain `vendor-documents.*`/`vendor-payout-accounts.*` keys (coordinated with `specs/030-vendor-audit`'s REQ-030-004, avoiding duplicate key definitions across the two modules).
- Acceptance: Every `vendorPermission:` key referenced anywhere across `Modules/Vendor`/`Modules/VendorAdmin` appears in exactly one ACL registry file.

### Test Coverage & Consistency

**REQ-031-008**: The VendorAdmin module must have a `Modules/VendorAdmin/tests/Feature` suite registered in `phpunit.xml`, covering VendorAdmin CRUD (both guards), dual-scoping enforcement (REQ-031-001), vendor-role scoping (REQ-031-002/003), and the delete/restore fix (REQ-031-005/006).
- Acceptance: `php artisan test Modules/VendorAdmin` runs and passes.

**REQ-031-009**: `CheckPermission.php` must declare `strict_types=1`.
- Acceptance: File declares it.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| `vendor-api` guard has no tenant-workspace dual-scoping (mirrors `specs/030-vendor-audit`) | Constitution Principle IV (NON-NEGOTIABLE) | Critical |
| `vendor_roles` has no `vendor_id` column — global role catalog (mirrors `specs/028-tenant-admin-audit`) | Constitution Principle I | Critical |
| `CheckPermission` 401/403 body mismatch | Response envelope convention (already fixed in `specs/025-admin-audit`) | Medium |
| Admin/vendor-portal `destroy` hard-deletes `vendor_admins`, inconsistent with self-service soft-delete | Constitution Principle V (soft-removal pattern) | Medium |
| `restoreVendorAdminAccount` never clears `deleted_by_user_at`; correct `restoreAccount()` method exists but is dead code | Runtime correctness | Medium |
| Zero test coverage; module absent from `phpunit.xml` | Constitution Principle VII | High |
| `vendor_acl.php` missing `vendor-documents.*`/`vendor-payout-accounts.*` keys | Constitution Principle IV (coordinated with `specs/030-vendor-audit`) | Low |
| `vendor_admins` migration lives in `VendorAdmin` module but is cross-module-referenced by `Vendor`-owned FKs (ordering quirk, documented as deliberate) | Module ownership boundary, informational | Informational |

## Success Criteria

- No vendor-portal request can act outside an approved `(vendor_id, tenant_id)` workspace.
- No vendor can list, view, or (where mutable) assign a role belonging to a different vendor.
- Permission-denied responses return HTTP 403 with a matching body.
- Staff-account deletion is soft (preserves the row, sets `deleted_by_user_at`) across every surface, not just self-service.
- Restoring an account clears the soft-delete marker.
- `php artisan test Modules/VendorAdmin` exists and passes.
- No behavior change to any already-working VendorAdmin CRUD, profile, address, or import/export flow.

## Tenant Isolation Rules

- `vendor_id` for `VendorAdmin` accounts is already correctly resolved from guard context, never the request body — correct today.
- The tenant dimension of the dual-scope rule is entirely missing (Critical gap, REQ-031-001) — this spec closes it using the same middleware built in `specs/030-vendor-audit`.
- `VendorRole` currently has no vendor scoping at all (Critical gap, REQ-031-002/003).

## Key Entities

| Entity | Description | Scoped? |
|--------|-------------|----------------|
| VendorAdmin (`vendor_admins`) | Staff account for the vendor portal | Vendor-scoped (correct); tenant dimension missing (fixed by this spec) |
| VendorRole (`vendor_roles`) | RBAC role | **No — Critical gap, fixed by this spec** |
| VendorAdminAddress, VendorAdminProfile | 1:1 satellite records | Vendor-scoped (via admin) |
| VendorAdminOtp, VendorAdminInvite | OTP / invite lifecycle | Vendor-scoped (via admin) |

## Reference Modules

- `specs/030-vendor-audit` (`Modules/Vendor`) — the `ResolveVendorTenantMiddleware` this spec consumes/extends, and the coordinated ACL-key fix (REQ-031-007).
- `specs/028-tenant-admin-audit` (`Modules/TenantAdmin`) — the exact backfill strategy (duplicate-role-per-referencing-entity) this spec reuses for `vendor_roles`.
- `specs/025-admin-audit` (`Modules/Admin`) — the `CheckPermission` 401/403 fix pattern.

## Documentation Sources

- `documentation/modules/vendor-admin.md`, `documentation/business-requirements/vendor-admin.md`
- `documentation/multitenancy.md`, `documentation/business-rules.md`, `documentation/api-reference.md`
- `.specify/memory/constitution.md`

## Edge Cases

- Does `Modules/VendorAdmin` build its own copy of the dual-scope middleware, or share the one built in `specs/030-vendor-audit`? → Resolved in Clarifications.
- Same backfill-ambiguity question as `specs/028-tenant-admin-audit`: how should existing `vendor_roles` rows be assigned a `vendor_id` once the column is added? → Resolved in Clarifications (same strategy: duplicate per referencing vendor).

## Assumptions

- REQ-031-005's soft-delete fix does not change the self-service Auth-module deletion path — only the admin/vendor-portal `destroy` actions are updated to match it.
- REQ-031-007 is coordinated with, not duplicated against, `specs/030-vendor-audit`'s REQ-030-004 — implementation order should confirm which spec's tasks actually land the keys first and avoid a conflicting migration/config edit.

## Dependencies

- **Requires**: Admin (025), Auth (026), Tenant (027), TenantAdmin (028), User (029), Vendor (030) — all audited earlier this tier; this spec directly builds on Vendor's `ResolveVendorTenantMiddleware` (030) and TenantAdmin's backfill precedent (028).
- **Enables**: This closes out Tier 2's Foundation audits (Settings, IMPLEMENT-bucket, is the last Tier 2 item).

## Out of Scope

- No redesign of the RBAC permission-array model itself — only its missing vendor partition.
- No change to `Modules/Auth`'s self-service account-deletion path — already correct.
- No new vendor-portal role-mutation capability — the vendor-portal role controller remains read-only, per its existing, intentional design.

## Clarifications

### Session 2026-07-07

- Q: Should `Modules/VendorAdmin` implement its own tenant-resolution middleware, or share/reuse the `ResolveVendorTenantMiddleware` already specified in `specs/030-vendor-audit` for `Modules/Vendor`? → A: Share the same middleware — both modules serve the same `vendor-api` guard and the same underlying dual-scope rule (`vendor_id` + approved `tenant_id`); the middleware belongs on the shared `vendor-api` route group/kernel registration (or in a shared location such as `Modules/Vendor` since it owns `tenant_vendors`), not duplicated per-module. Rationale: Convention Over Invention — one resolution mechanism for one guard-wide rule, consistent with how `ResolvesTenantContext` is a single shared trait used across multiple modules for the `tenant-api`/`user-api` guards.
- Q: How should existing `vendor_roles` rows be backfilled with a `vendor_id` once the column is added? → A: Duplicate each referenced role once per distinct vendor that uses it (identical strategy to `specs/028-tenant-admin-audit`'s `tenant_roles` resolution), then repoint each `VendorAdmin.role_id` to its vendor's new copy. Rationale: identical reasoning as the TenantAdmin precedent — zero capability loss, no invented new rule, mechanical and safe.

## Notes

- Two design decisions above (shared vs. duplicated middleware, backfill strategy) were resolved by direct reuse of precedent already established in this same tier's audits (`specs/030-vendor-audit`, `specs/028-tenant-admin-audit`). All other requirements are directly determined by comparing code to the constitution and to those two sibling specs' already-established fixes.
