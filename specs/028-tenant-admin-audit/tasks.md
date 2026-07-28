# Tasks: TenantAdmin Module — Compliance Audit

**Input**: Design documents from `/specs/028-tenant-admin-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage; this module carries the tier's highest-stakes fix).

**Organization**: US1 = Tenant Role Schema + Backfill (CRITICAL), US2 = Tenant Role Read/Assignment Scoping (CRITICAL), US3 = Bulk Import Tenant Safety (CRITICAL), US4 = Uniqueness Validation Correction (HIGH), US5 = Migration Correctness (HIGH), US6 = Defense-in-Depth Hardening (MEDIUM), US7 = Test Coverage & Consistency (MEDIUM/LOW).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

• [X] T001 Confirm current branch is `028-tenant-admin-audit` and working tree is clean (`git status`)
• [X] T002 Add `Modules/TenantAdmin/tests` test suite entry to `phpunit.xml`

---

## Phase 2: US1 — Tenant Role Schema + Backfill (CRITICAL)

**Goal**: `tenant_roles` gains a `tenant_id` column; every existing role reference is backfilled without capability loss.

**Independent Test**: Every pre-existing `TenantAdmin.role_id` resolves post-migration to a role with identical `permission_type`/`permissions`, now owned by that admin's tenant.

• [X] T003 [US1] Write migration `add_tenant_id_to_tenant_roles_table.php`: add nullable `tenant_id` (FK → `tenants`, cascade delete) to `tenant_roles`
• [X] T004 [US1] Write the backfill step (same migration or a follow-up data migration): for each `role_id` referenced by ≥1 `TenantAdmin`, duplicate the role once per distinct referencing tenant, repoint each `TenantAdmin.role_id` to its tenant's new copy (depends on T003)
• [X] T005 [US1] Make `tenant_roles.tenant_id` non-nullable once backfilled; write a correct, working `down()` reversing both the column and (where feasible) the duplication (depends on T004)
• [X] T006 [US1] Add `tenant_id` to `TenantRole`'s `$fillable` and a `tenant()` `belongsTo` relation in `Modules/TenantAdmin/App/Models/TenantRole.php` (depends on T003)
• [X] T007 [US1] Feature test: run the backfill against a fixture with roles shared across multiple tenants; assert every `TenantAdmin.role_id` still resolves correctly post-migration, in `Modules/TenantAdmin/tests/Feature/TenantRoleBackfillTest.php` (depends on T004)

**Checkpoint**: US1 complete — schema now supports tenant partitioning.

---

## Phase 3: US2 — Tenant Role Read/Assignment Scoping (CRITICAL)

**Goal**: Role list/dropdown/show and role assignment on store/update are scoped to the acting tenant.

**Independent Test**: Tenant A cannot list, view, or assign Tenant B's roles.

• [X] T008 [US2] Add a `tenantId()` filter method to `Modules/TenantAdmin/App/Filters/TenantRoleFilter.php` (depends on T006)
• [X] T009 [US2] Update `Modules/TenantAdmin/App/Http/Controllers/Tenant/TenantRoleController.php:44-99` so the already-merged `tenant_id` is actually consumed by the filter (depends on T008)
• [X] T010 [US2] Add an ownership check to `TenantRoleController::show()` (`:101-116`) returning 404 for a role not owned by the acting tenant (depends on T006)
• [X] T011 [US2] Fix `Modules/TenantAdmin/App/Http/Requests/Tenant/TenantAdmin/StoreTenantAdminRequest.php:21` to scope the `role_id` exists-check via `->where('tenant_id', $tenantId)` (depends on T006)
• [X] T012 [US2] Fix `Modules/TenantAdmin/App/Http/Requests/Tenant/TenantAdmin/UpdateTenantAdminRequest.php:23` (currently throws a SQL error) to correctly scope via the now-real `tenant_id` column (depends on T006)
• [X] T013 [US2] Fix `Modules/TenantAdmin/App/Imports/Concerns/ProcessesTenantAdminImportRows.php:236` to scope `role_id` validation to the importing tenant (depends on T006)
• [X] T014 [US2] Feature test: Tenant A cannot list/view/assign Tenant B's role; assigning a foreign-tenant role_id returns 422, in `Modules/TenantAdmin/tests/Feature/TenantRoleControllerTest.php` (depends on T008-T013)

**Checkpoint**: US2 complete — the read/assignment leak is closed.

---

## Phase 4: US3 — Bulk Import Tenant Safety (CRITICAL)

**Goal**: Import never mutates another tenant's admin record.

**Independent Test**: Importing a row matching another tenant's admin's email creates a new tenant-scoped record; the other tenant's record is untouched.

• [X] T015 [US3] Fix `ProcessesTenantAdminImportRows::findExistingTenantAdmin()` (`:286-302`) to filter by `tenant_id`, so a foreign-tenant match is treated as "no existing record" and results in `create`, not `update` (`:328-337`)
• [X] T016 [US3] Feature test: import a row whose email matches a different tenant's admin; assert a new record is created for the importing tenant and the other tenant's admin (role_id, is_active, blocked, password) is byte-for-byte unchanged, in `Modules/TenantAdmin/tests/Feature/TenantAdminImportTest.php` (depends on T015)

**Checkpoint**: US3 complete — the cross-tenant mutation path is closed.

---

## Phase 5: US4 — Uniqueness Validation Correction (HIGH)

**Goal**: Email/phone/username validation matches the DB's per-tenant composite uniqueness.

**Independent Test**: Two different tenants can share an email/phone/username; duplicates within the same tenant are still rejected.

• [X] T017 [P] [US4] Fix `StoreTenantAdminRequest`'s email/phone/username unique rules to scope to `(tenant_id, ...)` instead of globally
• [X] T018 [P] [US4] Fix `UpdateTenantAdminRequest`'s equivalent rules the same way
• [X] T019 [US4] Feature test: two tenants can each create an admin with the same email; a duplicate within one tenant is rejected, in `Modules/TenantAdmin/tests/Feature/TenantAdminControllerTest.php` (depends on T017, T018)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Migration Correctness (HIGH)

**Goal**: OTP migration's `down()` drops the correct table.

• [X] T020 [US5] Fix `2025_11_25_092107_create_tenant_admin_o_t_ps_table.php:29` to drop `tenant_admin_o_t_ps` instead of `admin_o_t_ps`
• [X] T021 [US5] Feature/manual test: roll back this migration; confirm `tenant_admin_o_t_ps` is dropped and `admin_o_t_ps` is untouched (depends on T020)

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — Defense-in-Depth Hardening (MEDIUM)

• [X] T022 [P] [US6] Add ownership verification to `TenantAdminService::updateOne/deleteOne/toggleIsActive/restoreTenantAdminAccount` in `Modules/TenantAdmin/App/Services/TenantAdminService.php:116-199`, so these methods are safe even if called without a prior Controller-level check
• [X] T023 [P] [US6] Change `Modules/TenantAdmin/App/Repositories/TenantOtpRepository.php:8` to `extends CustomBaseRepository`
• [X] T024 [P] [US6] Fix `Modules/TenantAdmin/App/Http/Middleware/CheckPermission.php:19-24` to return HTTP 403 matching its `statusCode: 403` body

**Checkpoint**: US6 complete.

---

## Phase 8: US7 — Test Coverage & Consistency (MEDIUM/LOW)

• [X] T025 [P] [US7] Write `Modules/TenantAdmin/tests/Feature/TenantAdminControllerTest.php` (if not already covering it from T019) for full CRUD across both guards (401/403/422/200/201/404)
• [X] T026 [P] [US7] Add `declare(strict_types=1);` to the 22 files identified in the audit report (Filters, Middleware, Models, Notifications, Providers, Repositories, Resources — see research.md/audit findings for the full list)
• [X] T027 Correct `documentation/modules/tenant.md`'s TenantAdmin section (or split into a dedicated `documentation/modules/tenant-admin.md`) to remove the stale `stancl/tenancy` auto-scoping claim and describe the real, now-fixed tenant-scoping mechanism

---

## Phase 9: Polish & Cross-Cutting Concerns

• [X] T028 [P] Run `./vendor/bin/pint` against all modified `Modules/TenantAdmin` files
• [X] T029 Run `specs/028-tenant-admin-audit/quickstart.md` scenarios 1–6 end-to-end
• [X] T030 Update `specs/SPEC-KIT-BACKLOG.md` row for `028-tenant-admin-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: No dependency on other stories — must land first since US2/US3 depend on the `tenant_id` column existing.
- **US2 (Phase 3)**: Depends on US1 (T006).
- **US3 (Phase 4)**: Independent of US1/US2, but logically related (same import file).
- **US4 (Phase 5)**: Independent.
- **US5 (Phase 6)**: Independent.
- **US6 (Phase 7)**: Independent.
- **US7 (Phase 8)**: Depends on T002 and benefits from prior stories' test tasks being written.
- **Polish (Phase 9)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (schema + backfill) → US2 (read/assignment scoping) → US3 (import safety) — the three Critical tenant-isolation fixes, in this exact order since US2/US3 build on US1's column.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–3, especially the backfill verification (Scenario 2) before proceeding.
3. US4/US5/US6/US7 (High/Medium/Low) — can proceed in any order once the Critical path is verified.
