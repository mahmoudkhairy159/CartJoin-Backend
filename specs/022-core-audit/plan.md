# Implementation Plan: Core Module — Compliance Audit

**Branch**: `022-core-audit` | **Date**: 2026-07-07 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/022-core-audit/spec.md`

## Summary

Core already has real, correct business logic for Color/Tag (its two fully-compliant entities). This plan closes eight targeted gaps: move `CoreConfig` and `PresignedUpload` behind Service interfaces (currently controller→repository / controller→concrete-service), bind `WorkingHoursService` in the provider, add transaction wrapping to `PresignedUploadService`, add a dedicated `uploads.generate` permission to gate presigned-upload generation (removing the user-api guest exception per Clarifications), align `CoreConfigRepository` with `CustomBaseRepository`, add standard enum helpers to `WeekDay`, and resolve the missing admin Colors show-route question. No new entities, no new migrations, no behavior change to Color/Tag.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `php-open-source-saver/jwt-auth`, `tucker-eric/eloquentfilter` — all already in use by Core, no new dependency introduced.

**Storage**: MySQL/MariaDB via existing Core migrations (`colors`, `tags`, `core_configs`, `working_hours`, `working_hour_slots`) — no schema change.

**Testing**: PHPUnit feature tests (`php artisan test`), hitting real endpoints through guard + permission middleware, per Constitution Principle VII.

**Target Platform**: Existing Laravel API (admin/tenant/user surfaces).

**Project Type**: Web service module (`Modules/Core`).

**Performance Goals**: No change — this is a structural/authorization refactor, not a performance-sensitive change.

**Constraints**: Zero behavior regression for Color/Tag and for already-correct Config/Upload read paths; the one deliberate behavior change (removing guest presigned-upload access) is documented in spec.md Clarifications.

**Scale/Scope**: Single module, 8 requirements, no new entities.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — PASS. Core's entities are intentionally platform-wide (Color, Tag, CoreConfig) or indirectly scoped via their polymorphic owner (WorkingHour). No change to tenant scoping; nothing in this plan touches `tenant_id` filtering.
- **Principle II (Module-First Architecture)** — PASS, and this plan is what brings Core into full compliance: REQ-022-001/002/003 close the exact gap this principle flags (Controller must delegate only to a Service interface — CoreConfigController currently violates this).
- **Principle III (Convention Over Invention)** — PASS. No new patterns introduced; every fix reuses the existing Service/Repository/Interface pattern already used by Color/Tag.
- **Principle IV (Layered Guards and RBAC)** — PASS, and REQ-022-005 closes a real gap (presigned-upload endpoints currently ship without a permission check on admin/tenant, violating "No endpoint ships without a guard AND a permission check").
- **Principle V (Migration Discipline)** — N/A, no migrations in this plan.
- **Principle VI (API Surface Consistency)** — PASS. Route names/prefixes are unchanged; only middleware and permission keys are added.
- **Principle VII (Observability and Testability)** — PASS. New feature tests will cover the refactored Config/Upload endpoints through guard + permission middleware (Phase 2 tasks).

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/022-core-audit/
├── plan.md              # This file
├── research.md          # Phase 0 output
├── data-model.md        # Phase 1 output (no new entities — documents unchanged entities + interface additions)
├── quickstart.md        # Phase 1 output
├── contracts/           # Phase 1 output (permission + route contract deltas)
└── tasks.md             # Phase 2 output (/speckit.tasks — not created here)
```

### Source Code (repository root)

```text
Modules/Core/
├── App/
│   ├── Contracts/
│   │   ├── CoreConfigServiceInterface.php        # NEW
│   │   ├── PresignedUploadServiceInterface.php   # NEW
│   │   └── WorkingHoursServiceInterface.php      # NEW (if not already present)
│   ├── Services/
│   │   ├── CoreConfigService.php                 # NEW — wraps existing CoreConfigRepository
│   │   ├── PresignedUpload/PresignedUploadService.php   # MODIFIED — implements interface, adds DB::transaction
│   │   └── WorkingHoursService.php                # MODIFIED — bound in provider only, no logic change
│   ├── Repositories/
│   │   └── CoreConfigRepository.php               # MODIFIED — extends CustomBaseRepository
│   ├── Enums/
│   │   └── WeekDay.php                            # MODIFIED — add standard helper methods
│   ├── Http/Controllers/{Admin,Tenant,User}/
│   │   ├── CoreConfigController.php               # MODIFIED — inject CoreConfigServiceInterface
│   │   └── PresignedUploadController.php          # MODIFIED — inject PresignedUploadServiceInterface
│   └── Providers/CoreServiceProvider.php          # MODIFIED — bind the 3 new/updated interfaces
├── config/acl.php                                  # MODIFIED — add `uploads.generate` permission
├── config/tenant_acl.php                           # MODIFIED — add `uploads.generate` permission
├── routes/{admin-api,tenant-api,user-api}.php      # MODIFIED — add permission middleware / require auth
└── tests/Feature/                                  # NEW — coverage for the refactored endpoints
```

**Structure Decision**: No structural change to the module's directory layout — this plan adds files into the existing `Contracts/`, `Services/`, `Enums/` directories following Core's current organization (matches the pattern already used by `ColorServiceInterface`/`ColorService`).

## Complexity Tracking

*No Constitution Check violations — table not needed.*
