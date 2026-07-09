# Implementation Plan: Notification Module — Compliance Audit

**Branch**: `024-notification-audit` | **Date**: 2026-07-07 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/024-notification-audit/spec.md`

## Summary

Notification is the most mature module audited in Tier 1 — a 1,393-line service, a resilient queued job with retries/backoff/circuit-breaker, and excellent documentation. This plan closes one confirmed NON-NEGOTIABLE Principle II violation (`NotificationRepository` doesn't extend the required Prettus-based class), one data-integrity gap (broadcast writes aren't transactional), and one optional performance hardening (statistics endpoint's query count). No new entities, no migrations, no change to the job's already-compliant queueing/retry behavior.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter`, Laravel's queue system (already in use via `ShouldQueue`) — no new dependency.

**Storage**: MySQL/MariaDB via existing `system_notifications`/`system_notification_users` tables — no schema change.

**Testing**: PHPUnit feature tests, including a query-count assertion for REQ-024-003 and a transaction-rollback test for REQ-024-002.

**Target Platform**: Existing Laravel API (admin/tenant/user surfaces) + queue workers.

**Project Type**: Web service module (`Modules/Notification`).

**Performance Goals**: Statistics endpoint drops from 6 queries to 1 (REQ-024-003); no other performance target changes.

**Constraints**: Zero behavior regression for send/broadcast/read/topic-subscription flows and for `SendNotificationJob`'s existing resilience features; job dispatch must happen strictly after the REQ-024-002 transaction commits (no queued-job-sees-uncommitted-data race).

**Scale/Scope**: Single module, 3 requirements (1 CRITICAL, 1 MEDIUM, 1 optional LOW), no new entities.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — PASS. Notification's recipient scoping is polymorphic-user-based, not tenant-column-based, and this audit confirmed no cross-tenant leakage; nothing here changes that.
- **Principle II (Module-First Architecture)** — This is the principle this plan brings into compliance: `NotificationRepository` currently does NOT extend `Prettus\Repository\Eloquent\BaseRepository` (or the project's `CustomBaseRepository` extension of it), which is stated as a NON-NEGOTIABLE MUST. REQ-024-001 closes this. **Without REQ-024-001, this plan would be rejected per Governance** ("Plans that violate a NON-NEGOTIABLE principle (I, II, IV) are rejected") — so REQ-024-001 is treated as mandatory, not optional, in Phase 2 tasks.
- **Principle III (Convention Over Invention)** — PASS. No new patterns; the repository migration reuses the exact `CustomBaseRepository` pattern already used by Core/Area/every other module.
- **Principle IV (Layered Guards and RBAC)** — PASS. No change to guards/permissions; already compliant (confirmed: `statistics()` is correctly gated by `permission:notifications.show`, contrary to an initial audit-agent hedge that was checked and found unfounded).
- **Principle V (Migration Discipline)** — N/A, no migrations in this plan.
- **Principle VI (API Surface Consistency)** — PASS. No route/name changes.
- **Principle VII (Observability and Testability)** — PASS, and already excellently implemented (queued job, retries, backoff, circuit breaker, rate limiting, metrics) — this plan adds test coverage for the two behavioral changes (REQ-024-002, REQ-024-003) without touching the job itself.

No violations requiring Complexity Tracking justification — REQ-024-001 directly resolves the one real gate concern rather than seeking an exception.

## Project Structure

### Documentation (this feature)

```text
specs/024-notification-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Notification/
├── App/
│   ├── Repositories/NotificationRepository.php    # MODIFIED — extends CustomBaseRepository
│   ├── Services/NotificationService.php            # MODIFIED — sendBroadcast() transaction boundary
│   └── Http/Controllers/Admin/NotificationController.php   # MODIFIED — statistics() single aggregate query (optional)
└── tests/Feature/                                   # NEW — repository-compliance test, broadcast-transaction test, statistics-query-count test
```

**Structure Decision**: No structural change. `NotificationRepository` gains an `extends CustomBaseRepository` clause (matching every other module's Repository); `NotificationService::sendBroadcast()`'s existing loop is restructured so DB writes happen inside `DB::transaction()` and job dispatches happen after, using Laravel's standard post-commit dispatch pattern (`DB::afterCommit` or dispatching outside the transaction closure).

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-024-001 resolves the one real gate concern.*
