# Implementation Plan: VendorAdmin Module — Compliance Audit

**Branch**: `031-vendor-admin-audit` | **Date**: 2026-07-07 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/031-vendor-admin-audit/spec.md`

## Summary

VendorAdmin's layering, Form Requests, and vendor-identity scoping are correct, but this module repeats two Critical patterns already found and fixed elsewhere this tier: the `vendor-api` guard has no tenant-workspace dual-scoping (same gap as `Modules/Vendor`, closed by sharing that module's `ResolveVendorTenantMiddleware`), and `vendor_roles` has no `vendor_id` column (same gap as `TenantAdmin`'s `tenant_roles`, closed via the identical duplicate-per-referencing-entity backfill). This plan also fixes a `CheckPermission` 401/403 bug, a hard-delete/soft-restore inconsistency, a dead restore method, an ACL catalog gap coordinated with `specs/030-vendor-audit`, and establishes baseline test coverage.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` — no new dependency. Consumes `Modules/Vendor`'s `ResolveVendorTenantMiddleware` (from `specs/030-vendor-audit`) rather than duplicating it.

**Storage**: MySQL/MariaDB. **New migration required**: add `vendor_id` to `vendor_roles` (FK → `vendors`, cascade delete) with a duplicate-per-referencing-vendor backfill, identical strategy to `specs/028-tenant-admin-audit`'s `tenant_roles` fix.

**Testing**: PHPUnit feature tests under `Modules/VendorAdmin/tests/Feature`, registered in `phpunit.xml`; includes dual-scoping and vendor-role-scoping assertions, and a soft-delete/restore assertion.

**Target Platform**: Existing Laravel API (admin/vendor surfaces).

**Project Type**: Web service module (`Modules/VendorAdmin`).

**Performance Goals**: No performance targets change.

**Constraints**: Zero behavior regression for already-correct VendorAdmin CRUD and vendor-identity scoping; the `vendor_roles` backfill must not silently drop any vendor's ability to use its existing role definitions, mirroring `specs/028-tenant-admin-audit`'s exact constraint; REQ-031-007's ACL key addition must not conflict with `specs/030-vendor-audit`'s REQ-030-004 — implementation-time coordination required (whichever module's tasks land first should define the keys; the other should reference, not redefine).

**Scale/Scope**: Single module, 9 requirements (2 Critical, 3 Medium, 1 High-coverage, 2 Low/consistency), 1 new migration (schema + backfill).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — This is the principle REQ-031-002/003 bring into compliance (the `vendor_roles` global-catalog gap, same class of violation as `specs/028-tenant-admin-audit`'s `tenant_roles` finding). **Without these, vendor role data remains cross-vendor readable/selectable** — treated as mandatory.
- **Principle II (Module-First Architecture)** — PASS overall; no layering bypass found or introduced.
- **Principle III (Convention Over Invention)** — PASS. Both Critical fixes (REQ-031-001, 002) explicitly reuse precedent already established this tier rather than inventing new mechanisms, per Clarifications.
- **Principle IV (Layered Guards and RBAC)** — This is the principle REQ-031-001 brings into compliance: the vendor-api guard's dual-scope requirement (NON-NEGOTIABLE) is currently entirely unenforced here too, exactly as found in `Modules/Vendor`. **Without REQ-031-001, this plan would leave the constitution's central vendor-scoping invariant broken for the account layer** — mandatory, non-negotiable.
- **Principle V (Migration Discipline)** — REQ-031-002 (new migration) and REQ-031-005 (soft-delete consistency) are this principle's direct concerns; the new migration will have a correct, working `down()`.
- **Principle VI (API Surface Consistency)** — PASS; no route/name changes.
- **Principle VII (Observability and Testability)** — REQ-031-008 brings this into compliance; zero existing coverage today.

No violations requiring Complexity Tracking justification — REQ-031-001 and REQ-031-002/003 (both NON-NEGOTIABLE-adjacent, Principle I/IV) directly resolve the real gate concerns.

## Project Structure

### Documentation (this feature)

```text
specs/031-vendor-admin-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/VendorAdmin/
├── Database/migrations/
│   └── YYYY_MM_DD_HHMMSS_add_vendor_id_to_vendor_roles_table.php   # NEW — column + FK + backfill (REQ-031-002)
├── App/
│   ├── Models/VendorRole.php                                        # MODIFIED — add vendor_id fillable + vendor() relation (REQ-031-002)
│   ├── Filters/VendorRoleFilter.php                                 # MODIFIED — add vendorId() filter (REQ-031-003)
│   ├── Http/
│   │   ├── Controllers/Vendor/{VendorAdminController,VendorRoleController}.php  # MODIFIED — consume the shared tenant-resolution middleware/context (REQ-031-001); enforce vendor filter on role list/show (REQ-031-003)
│   │   └── Middleware/CheckPermission.php                           # MODIFIED — 401→403 fix + strict_types (REQ-031-004, REQ-031-009)
│   ├── Services/VendorAdminService.php                              # MODIFIED — destroy() uses deleteAccount() pattern (REQ-031-005); restoreVendorAdminAccount() clears deleted_by_user_at (REQ-031-006)
│   └── config/vendor_acl.php                                         # MODIFIED — add missing keys, coordinated with specs/030-vendor-audit (REQ-031-007)
└── tests/Feature/                                                    # NEW — VendorAdminControllerTest, VendorRoleControllerTest, VendorAdminDeleteRestoreTest
```

**Structure Decision**: One new migration (mirroring `specs/028-tenant-admin-audit`'s backfill pattern exactly), route-group-level consumption of `specs/030-vendor-audit`'s middleware (no new middleware class here), otherwise in-place fixes.

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-031-001 and REQ-031-002/003 resolve the two NON-NEGOTIABLE-adjacent gate concerns, reusing established precedent.*
