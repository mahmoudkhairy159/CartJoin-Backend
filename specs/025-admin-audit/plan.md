# Implementation Plan: Admin Module — Compliance Audit

**Branch**: `025-admin-audit` | **Date**: 2026-07-07 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/025-admin-audit/spec.md`

## Summary

Admin is the platform-actor module (Admin accounts, RBAC Roles, OTP records) with sound Controller→Service→Repository→Model layering already in place. This plan fixes one response-envelope bug (`CheckPermission` middleware's mismatched 401/403), one queue-naming miss (`ImportAdminsJob` not on the `imports` queue), one security hardening item (hardcoded import fallback password), adds a baseline feature-test suite (currently zero coverage), and closes three small consistency gaps (missing `strict_types`, a magic-property route-param read, a Controller-level business-logic leak). No new entities, no migrations, no behavior change to any already-working endpoint.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter`, `astrotomic/laravel-translatable`, `php-open-source-saver/jwt-auth`, Laravel's queue system (`ImportAdminsJob` already `ShouldQueue`) — no new dependency.

**Storage**: MySQL/MariaDB via existing `admins`, `roles`, `role_translations`, `admin_o_t_ps` tables — no schema change.

**Testing**: PHPUnit feature tests under `Modules/Admin/tests/Feature`, registered in `phpunit.xml`; includes a `Queue::fake()` assertion for REQ-025-002 and an envelope-shape assertion for REQ-025-001.

**Target Platform**: Existing Laravel API (`admin-api` guard only) + queue workers.

**Project Type**: Web service module (`Modules/Admin`).

**Performance Goals**: No performance targets change; this is a correctness/consistency/coverage plan, not an optimization.

**Constraints**: Zero behavior regression for list/show/store/update/deactivate/export/dropdown endpoints and for the RBAC permission model itself; the REQ-025-003 password fix must not change validation order or rejection behavior for otherwise-invalid import rows.

**Scale/Scope**: Single module, 7 requirements (3 High, 4 Medium), no new entities.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — N/A/PASS. Admin is intentionally platform-level with no `tenant_id` column; nothing in this plan introduces tenant scope or changes that.
- **Principle II (Module-First Architecture)** — PASS already. Controllers→Services→Repositories all correctly layered and bound in `AdminServiceProvider`. REQ-025-007 (moving the super-admin delete-guard out of `RoleController` into `RoleService`) *strengthens* this principle rather than fixing a violation of it.
- **Principle III (Convention Over Invention)** — PASS. Every fix reuses an existing project pattern: `Str::password()` for REQ-025-003 (Laravel's built-in primitive, per Clarifications), `$this->route('id')` (already used by the sibling `UpdateRoleRequest`) for REQ-025-006, and `RoleService`'s existing override pattern for REQ-025-007. No new architectural pattern introduced.
- **Principle IV (Layered Guards and RBAC)** — This is the principle REQ-025-001 brings fully into compliance: `CheckPermission` middleware currently returns HTTP 401 with a body claiming `statusCode: 403` for an authenticated-but-unauthorized admin — the status code and body must agree, and 403 is the semantically correct code for this case. **Without REQ-025-001, the permission-layer response contract remains internally inconsistent** — treated as mandatory, not optional, in Phase 2 tasks.
- **Principle V (Migration Discipline)** — N/A, no migrations in this plan.
- **Principle VI (API Surface Consistency)** — PASS. No route/name changes; route naming already fully compliant (`admin-api.<entity>.<action>`).
- **Principle VII (Observability and Testability)** — This is the principle REQ-025-004 brings into compliance: zero existing test coverage for the module. REQ-025-004 adds the baseline suite; not optional.

No violations requiring Complexity Tracking justification — REQ-025-001 and REQ-025-004 directly resolve the two real gate concerns rather than seeking an exception.

## Project Structure

### Documentation (this feature)

```text
specs/025-admin-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Admin/
├── App/
│   ├── Http/
│   │   ├── Middleware/CheckPermission.php                       # MODIFIED — 401→403 status/body agreement (REQ-025-001)
│   │   ├── Controllers/RoleController.php                       # MODIFIED — remove inline super-admin check (REQ-025-007)
│   │   └── Requests/Admin/UpdateAdminRequest.php                 # MODIFIED — request()->id → $this->route('id') (REQ-025-006)
│   ├── Services/
│   │   ├── AdminService.php                                      # MODIFIED — ImportAdminsJob dispatched onQueue('imports') (REQ-025-002)
│   │   └── RoleService.php                                       # MODIFIED — super-admin delete guard moved here (REQ-025-007)
│   ├── Imports/Concerns/ProcessesAdminImportRows.php              # MODIFIED — Str::password() fallback instead of hardcoded literal (REQ-025-003)
│   ├── Filters/{AdminsFilter,RolesFilter}.php                     # MODIFIED — add strict_types (REQ-025-005)
│   ├── Models/{Admin,Role,RoleTranslation}.php                    # MODIFIED — add strict_types (REQ-025-005)
│   ├── Providers/{AdminServiceProvider,EventServiceProvider,RouteServiceProvider}.php  # MODIFIED — add strict_types (REQ-025-005)
│   └── resources/{Admin,Role}/*.php                               # MODIFIED — add strict_types (REQ-025-005)
└── tests/Feature/                                                 # NEW — AdminControllerTest, RoleControllerTest (401/403/422/200/201/404 cases)
```

**Structure Decision**: No structural change. All fixes are in-place modifications to existing files; no new classes except the test suite. `phpunit.xml` gains one new test suite entry for `Modules/Admin/tests`.

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-025-001 and REQ-025-004 resolve the two real gate concerns.*
