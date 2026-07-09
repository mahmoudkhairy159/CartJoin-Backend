# Implementation Plan: ContactMessage Module — Compliance Audit

**Branch**: `041-contact-message-audit` | **Date**: 2026-07-08 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/041-contact-message-audit/spec.md`

## Summary

ContactMessage correctly derives `tenant_id` from the authenticated guard on submission, but has two Critical correctness bugs (a fatal undefined-method crash in the reports controller, and a broken FK assumption that breaks Tenant Admin status updates), zero rate limiting, and a doc-vs-code mismatch about guest access. This plan fixes both Critical bugs, adds rate limiting, corrects the documentation, reconciles assignment semantics, removes dead code, and establishes baseline test coverage.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` — no new dependency.

**Storage**: MySQL/MariaDB. **New migration required**: convert `contact_messages.updated_by` from an `admins`-FK-constrained column to a polymorphic `updated_by_id`/`updated_by_type` pair.

**Testing**: PHPUnit feature tests under `Modules/ContactMessage/tests/Feature`, registered in `phpunit.xml` (module has no `tests/` directory at all today).

**Target Platform**: Existing Laravel API, Admin/Tenant/User surfaces.

**Performance Goals**: None targeted by this plan.

**Constraints**: Zero behavior regression to already-working submission and triage functionality.

**Scale/Scope**: Single module, 7 requirements (2 Critical, 1 High, 2 Medium, 1 Low, 1 Medium test-coverage), 1 new migration.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-041-005 closes an indirect tenant-scoping gap on `assigned_to_id`; submission's `tenant_id` handling was already confirmed correct.
- **Principle II (Module-First Architecture)** — PASS; no layering change.
- **Principle III (Convention Over Invention)** — REQ-041-001's fix follows the established `BaseController` pattern; REQ-041-002's polymorphic conversion follows `TracksUserActionsTrait` convention (now a confirmed 3-module pattern this rollout, per Faqs' identical fix this tier).
- **Principle IV (Layered Guards and RBAC)** — PASS; no gap found.
- **Principle V (Migration Discipline)** — REQ-041-002's migration is the plan's one schema change; must have a correct `down()` that restores the original FK-constrained column shape (data-loss-aware, since the polymorphic conversion changes column semantics).
- **Principle VI (API Surface Consistency)** — PASS; no route/name changes (rate-limiting is middleware, not a route rename).
- **Principle VII (Observability and Testability)** — REQ-041-001 (crash fix) and REQ-041-007 (test coverage) both address this directly.

No violations requiring Complexity Tracking justification — REQ-041-001/002 are Critical correctness bugs, not NON-NEGOTIABLE Principle I/II/IV tenant-isolation/layering/RBAC breaks, so they don't trigger the stricter gate, but are still treated as must-fix given their severity.

## Project Structure

### Documentation (this feature)

```text
specs/041-contact-message-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/ContactMessage/
├── Database/migrations/
│   └── YYYY_MM_DD_HHMMSS_convert_updated_by_to_polymorphic_on_contact_messages_table.php   # NEW — REQ-041-002
├── App/
│   ├── Http/
│   │   ├── Controllers/Admin/Reports/ContactMessageReportController.php  # MODIFIED — fix crash (REQ-041-001)
│   │   └── Requests/Admin/ContactMessages/UpdateContactStatusRequest.php  # MODIFIED — assigned_to_id semantics (REQ-041-005)
│   ├── Services/ContactMessageService.php  # MODIFIED — polymorphic updated_by assignment (REQ-041-002)
│   ├── Enums/ContactMessageStatus.php  # MODIFIED — standard helper set
│   └── Filters/ContactMessageReplyFilter.php  # REMOVED — dead code (REQ-041-006)
├── routes/{user-api,admin-api,tenant-api}.php  # MODIFIED — throttle middleware (REQ-041-003)
└── tests/Feature/  # NEW (directory doesn't exist today) — ContactMessageControllerTest, ContactMessageStatusUpdateTest, ContactMessageRateLimitTest

documentation/modules/contact-message.md  # MODIFIED — correct guest-access description (REQ-041-004)
```

**Structure Decision**: One new migration (column-type conversion, not purely additive — `down()` must be data-aware). No new middleware class (uses Laravel's built-in `throttle`). One dead file removed.

## Complexity Tracking

*No Constitution Check violations requiring justification.*
