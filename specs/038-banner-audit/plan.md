# Implementation Plan: Banner Module — Compliance Audit

**Branch**: `038-banner-audit` | **Date**: 2026-07-08 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/038-banner-audit/spec.md`

## Summary

Banner is a fully implemented, well-layered module misdocumented as a scaffold. This plan removes the module's instance of the rollout's recurring `VendorAdmin.tenant_id` bug (currently dead but live code), documents the Admin surface's sanctioned body-sourced `tenant_id` exception, corrects `documentation/modules/banner.md`, brings the `BannerPlacement` enum to the standard helper contract, and establishes baseline test coverage.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter`, `astrotomic/laravel-translatable` — no new dependency.

**Storage**: MySQL/MariaDB. No schema change required.

**Testing**: PHPUnit feature tests under `Modules/Banner/tests/Feature`, registered in `phpunit.xml`.

**Target Platform**: Existing Laravel API, Admin/Tenant/User surfaces (Vendor surface stays stubbed per Clarifications).

**Performance Goals**: None targeted by this plan (locale over-fetch noted as Low severity, not remediated here — see Out of Scope).

**Constraints**: Zero behavior regression for already-working CRUD, scheduling, and storefront display.

**Scale/Scope**: Single module, 5 requirements (1 latent-Critical, 1 High doc-exception, 1 High doc-accuracy, 2 Medium).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-038-001 removes a broken tenant-resolution path before it can ever cause a real leak; REQ-038-002 documents Admin's sanctioned exception rather than changing behavior.
- **Principle II (Module-First Architecture)** — PASS; no layering change.
- **Principle III (Convention Over Invention)** — REQ-038-004 (enum helper set) brings the module into line.
- **Principle IV (Layered Guards and RBAC)** — REQ-038-001's removal of the dead vendor-guard code path is this plan's response to a latent Principle IV violation; no live vendor surface exists to bring into full compliance yet (deferred, per Clarifications, to a future Phase 2 spec).
- **Principle V (Migration Discipline)** — No new migration required.
- **Principle VI (API Surface Consistency)** — PASS; no route/name changes (vendor route file stays registered but empty).
- **Principle VII (Observability and Testability)** — REQ-038-005 brings this into compliance.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/038-banner-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Banner/
├── App/
│   ├── Services/BannerService.php  # MODIFIED — remove vendor-guard fallback (REQ-038-001), doc comment for Admin exception (REQ-038-002)
│   ├── Http/Controllers/User/BannerController.php  # MODIFIED — remove vendor-guard fallback (REQ-038-001)
│   └── Enums/BannerPlacement.php  # MODIFIED — add standard helper set (REQ-038-004)
└── tests/Feature/  # NEW — BannerControllerTest, BannerSchedulingTest, BannerTenantScopingTest

documentation/modules/banner.md  # MODIFIED — status, enum table, MVP criteria corrected (REQ-038-003)
```

**Structure Decision**: No new migration, no new middleware, no structural layering change. Fixes are within existing Service/Controller/Enum files plus a documentation correction.

## Complexity Tracking

*No Constitution Check violations requiring justification.*
