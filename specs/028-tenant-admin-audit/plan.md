# Implementation Plan: TenantAdmin Module — Compliance Audit

**Branch**: `028-tenant-admin-audit` | **Date**: 2026-07-07 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/028-tenant-admin-audit/spec.md`

## Summary

TenantAdmin's account CRUD is correctly tenant-scoped, but `TenantRole` has no `tenant_id` column at all — a global, unpartitioned role catalog. This plan adds the missing column (with a duplicate-per-tenant backfill per Clarifications), scopes every role list/show/assignment path to the acting tenant, closes a bulk-import path that can mutate another tenant's admin record, corrects uniqueness validation to match the DB's per-tenant composite constraints, fixes a migration `down()` bug, adds defense-in-depth ownership checks, and establishes baseline test coverage.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter`, `astrotomic/laravel-translatable` — no new dependency.

**Storage**: MySQL/MariaDB. **New migration required**: add `tenant_id` (foreign key to `tenants`, cascade delete) to `tenant_roles`, plus a data-migration step duplicating each existing role once per tenant that references it and repointing `TenantAdmin.role_id` accordingly (per Clarifications).

**Testing**: PHPUnit feature tests under `Modules/TenantAdmin/tests/Feature`, registered in `phpunit.xml`; includes cross-tenant role-scoping assertions and an import-safety assertion (importing a row matching another tenant's admin creates a new record, never mutates the other tenant's).

**Target Platform**: Existing Laravel API (admin/tenant surfaces).

**Project Type**: Web service module (`Modules/TenantAdmin`).

**Performance Goals**: No performance targets change.

**Constraints**: Zero behavior regression for already-correct `TenantAdmin` account CRUD; the `tenant_roles` backfill migration must not silently drop any tenant's ability to use its existing role definitions — every tenant currently referencing a shared role must end up with an equivalent, working, now-tenant-owned copy.

**Scale/Scope**: Single module, 11 requirements (6 Critical, 2 High, 3 Medium/Low-coverage groups), 1 new migration (schema + backfill).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — This is the principle REQ-028-001 through 004 bring into compliance, and it is the most severe gate concern found in this rollout so far: `tenant_roles` has no tenant partition at all, and the resulting read/assignment/import gaps are live cross-tenant exposure and mutation paths, not theoretical. **Without these four requirements, tenant data isolation — the constitution's central invariant — remains broken for the entire RBAC-role subsystem.** Treated as mandatory, non-negotiable in Phase 2 tasks.
- **Principle II (Module-First Architecture)** — PASS overall; REQ-028-008 (repository base-class fix) closes the one real gap, following the exact precedent already established in `specs/024-notification-audit`.
- **Principle III (Convention Over Invention)** — PASS. The Clarifications' backfill strategy (duplicate-per-referencing-tenant) and import-conflict resolution (create, don't reject) both explicitly defer to the existing schema's own design intent rather than inventing new rules.
- **Principle IV (Layered Guards and RBAC)** — REQ-028-009 brings the `CheckPermission` 401/403 mismatch into compliance, mirroring the already-fixed `Modules/Admin` pattern (`specs/025-admin-audit` REQ-025-001).
- **Principle V (Migration Discipline)** — REQ-028-001 (new tenant_id migration) and REQ-028-006 (fix wrong-table `down()`) are the principle's direct concerns here; every migration in this plan will have a correct, working `down()`.
- **Principle VI (API Surface Consistency)** — PASS; no route/name changes beyond the minor naming-consistency note (informational, not a requirement).
- **Principle VII (Observability and Testability)** — REQ-028-010 brings this into compliance; zero existing coverage today, and this module now carries the highest-stakes fix in the tier, making test coverage especially important.

No violations requiring Complexity Tracking justification — REQ-028-001 through 004 (Critical), REQ-028-006, and REQ-028-010 directly resolve the real gate concerns.

## Project Structure

### Documentation (this feature)

```text
specs/028-tenant-admin-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/TenantAdmin/
├── Database/migrations/
│   ├── YYYY_MM_DD_HHMMSS_add_tenant_id_to_tenant_roles_table.php   # NEW — column + FK + backfill (REQ-028-001)
│   └── 2025_11_25_092107_create_tenant_admin_o_t_ps_table.php       # MODIFIED — fix down() (REQ-028-006)
├── App/
│   ├── Models/TenantRole.php                                        # MODIFIED — add tenant_id fillable + tenant() relation (REQ-028-001)
│   ├── Filters/TenantRoleFilter.php                                 # MODIFIED — add tenantId() filter (REQ-028-002)
│   ├── Http/
│   │   ├── Controllers/Tenant/TenantRoleController.php              # MODIFIED — enforce tenant filter on index/dropdown/show (REQ-028-002)
│   │   └── Requests/Tenant/TenantAdmin/{Store,Update}TenantAdminRequest.php  # MODIFIED — tenant-scoped role_id + email/phone/username uniqueness (REQ-028-003, REQ-028-005)
│   ├── Imports/Concerns/ProcessesTenantAdminImportRows.php          # MODIFIED — tenant-scoped existing-record match + tenant-scoped role_id validation (REQ-028-004, REQ-028-003)
│   ├── Services/TenantAdminService.php                              # MODIFIED — add ownership checks to update/delete/toggle/restore (REQ-028-007)
│   ├── Repositories/TenantOtpRepository.php                         # MODIFIED — extends CustomBaseRepository (REQ-028-008)
│   └── Http/Middleware/CheckPermission.php                          # MODIFIED — 401→403 fix (REQ-028-009)
└── tests/Feature/                                                    # NEW — TenantRoleControllerTest (scoping), TenantAdminImportTest (safety), TenantAdminControllerTest
```

**Structure Decision**: One new migration (additive schema change + data backfill), no other structural change. The backfill migration is the highest-risk artifact in this plan and gets its own dedicated task with an explicit verification step (every pre-existing `TenantAdmin.role_id` still resolves to a working, equivalent role after migration).

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-028-001 through 004, 006, and 010 resolve the real gate concerns.*
