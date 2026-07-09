# Implementation Plan: Faqs Module — Compliance Audit

**Branch**: `039-faqs-audit` | **Date**: 2026-07-08 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/039-faqs-audit/spec.md`

## Summary

Faqs' layering reputation holds up, but the module has one Critical tenant-isolation gap (cross-tenant category linkage, same class of bug as Category's own audit this tier), a schema-drift crash risk on `updated_by` columns, and a Vendor surface with no real permission-key enforcement despite having permission-gated-looking routes. This plan closes all four, plus establishes baseline test coverage.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter`, `astrotomic/laravel-translatable` — no new dependency.

**Storage**: MySQL/MariaDB. **New migration required**: add `updated_by_id`/`updated_by_type` nullable morph columns to `faqs` and `faq_categories` (per Clarifications).

**Testing**: PHPUnit feature tests under `Modules/Faqs/tests/Feature`, registered in `phpunit.xml`.

**Target Platform**: Existing Laravel API, all four surfaces (Admin/Tenant/Vendor/User).

**Performance Goals**: None targeted by this plan.

**Constraints**: Zero behavior regression to already-correct CRUD, reorder, and translation functionality.

**Scale/Scope**: Single module, 5 requirements (1 Critical, 2 High, 1 Low, 1 Medium test-coverage), 1 new migration, 1 new config file.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-039-001 directly closes a Critical gap; this plan does not proceed without it as a mandatory task, per Governance's rule that plans violating a NON-NEGOTIABLE principle (I) are rejected.
- **Principle II (Module-First Architecture)** — PASS; no layering change.
- **Principle III (Convention Over Invention)** — REQ-039-002's `updated_by` fix and REQ-039-003's `vendor_acl.php` both follow existing platform-wide conventions rather than inventing new ones.
- **Principle IV (Layered Guards and RBAC)** — REQ-039-003 brings this into compliance; "no endpoint ships without a guard AND a permission check" was violated on the Vendor surface (guard present, permission check absent).
- **Principle V (Migration Discipline)** — REQ-039-002's new migration is additive with a correct `down()`.
- **Principle VI (API Surface Consistency)** — PASS; no route/name changes.
- **Principle VII (Observability and Testability)** — REQ-039-004 (error handling) and REQ-039-005 (test coverage) both address this.

No violations requiring Complexity Tracking justification — REQ-039-001 (Critical, Principle I) is a mandatory, non-optional task per Governance.

## Project Structure

### Documentation (this feature)

```text
specs/039-faqs-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Faqs/
├── Database/migrations/
│   └── YYYY_MM_DD_HHMMSS_add_updated_by_to_faqs_and_faq_categories_tables.php   # NEW — REQ-039-002
├── App/
│   ├── Http/
│   │   ├── Requests/Tenant/Faq/{Store,Update}FaqRequest.php  # MODIFIED — tenant-scoped faq_category_id (REQ-039-001)
│   │   └── Controllers/Vendor/{FaqController,FaqCategoryController}.php  # MODIFIED — vendorPermission: middleware, real 404/500 distinction (REQ-039-003, REQ-039-004)
├── config/
│   └── vendor_acl.php   # NEW — REQ-039-003
└── tests/Feature/  # NEW — FaqControllerTest, FaqTenantScopingTest, FaqVendorPermissionTest
```

**Structure Decision**: One new migration (additive), one new config file. No structural change to the Service/Repository layering.

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-039-001 resolves the one NON-NEGOTIABLE Principle I gate concern.*
