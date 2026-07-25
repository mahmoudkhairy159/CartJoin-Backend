# Implementation Plan: Reports Module — Implementation

**Branch**: `064-reports` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/064-reports/spec.md`

## Summary

Reports pre-computes commerce analytics via nightly snapshots into the
already-migrated `commerce_report_snapshots` table. This plan builds the
full snapshot architecture — a `ReportGeneratorInterface` registry, the
daily generation job, and read/export endpoints across Admin/Tenant/Vendor
— but registers real generators only for the two report types backed by
currently-real, populated data: Inventory levels and Coupon performance.
The other 15 documented report types are known to the registry by name but
produce the same explicit "not yet available" response Dashboard (063)
already established, rather than querying nonexistent Order/Payment data.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, Laravel's queue system (`exports` queue, already an established named queue in this codebase per `documentation/ai-context.md`) — no new dependency.

**Storage**: MySQL/MariaDB. No new migration — `commerce_report_snapshots` already exists with the correct schema.

**Testing**: PHPUnit feature tests under `Modules/Reports/tests/Feature` (registered in `phpunit.xml`), including a snapshot-reproducibility test for each in-scope generator and a job-resilience test (one tenant's failure doesn't block others).

**Target Platform**: Existing Laravel API — new Admin/Tenant/Vendor guards; User guard confirmed correctly absent (no row in the doc's Actors table).

**Performance Goals**: Report reads must never run a live aggregate query — always read the latest snapshot.

**Constraints**: An unregistered report type must always return the same stable "unavailable" shape. A single tenant's or report type's generation failure in the scheduled job must never abort the run for other tenants/types.

**Scale/Scope**: No new migrations. One new Contract/Service/Repository set, two concrete generators, one scheduled job (plus the doc's own documented cleanup job), ACL configs for three guards.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-064-005 dual-scopes every Vendor report request (`vendor_id` + resolved `tenant_id` + `tenant_vendors.approved`); wrong-scope access returns 404, not 403. `commerce_report_snapshots.tenant_id` nullability is reserved strictly for platform-wide snapshots, never a Tenant/Vendor-guard read.
- **Principle II (Module-First Architecture)** — `ReportGeneratorInterface` implementations query their own source module's tables directly (read-only aggregation, same narrowly-scoped exception reasoning as Dashboard's 063 R6) — this is pre-computed batch aggregation, not a request-time consumer bypassing a producer's business logic.
- **Principle III (Convention Over Invention)** — No new enum required; `report_type` remains a string key in the registry (matching Dashboard's 063 widget-key approach), since new report types are expected to be added incrementally as dependencies become real.
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php`/`tenant_acl.php`/`vendor_acl.php` registering `reports.show`/`reports.export` per the doc's own endpoint list.
- **Principle V (Migration Discipline)** — No new migration.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,vendor}/v1/reports/...` prefixes and `<surface>-api.reports.<action>` naming.
- **Principle VII (Observability and Testability)** — Feature tests from day one, including reproducibility tests for both in-scope generators and a job-resilience test for the scheduled snapshot run.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/064-reports/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Reports/App/
├── Models/
│   └── CommerceReportSnapshot.php   # NEW
├── Contracts/
│   ├── ReportServiceInterface.php        # NEW — generateSnapshot(), getLatestSnapshot(), export()
│   └── ReportGeneratorInterface.php      # NEW — generate(?int $tenantId, string $periodStart, string $periodEnd): array
├── Services/
│   ├── ReportService.php                 # NEW — registry + resolution + export orchestration
│   └── Generators/
│       ├── InventoryLevelsReportGenerator.php    # NEW
│       └── CouponPerformanceReportGenerator.php  # NEW
├── Repositories/
│   └── CommerceReportSnapshotRepository.php  # NEW — extends CustomBaseRepository
├── Http/
│   └── Controllers/
│       ├── Admin/ReportController.php     # NEW
│       ├── Tenant/ReportController.php    # NEW
│       └── Vendor/ReportController.php    # NEW
├── resources/{Admin,Tenant,Vendor}/Report/  # NEW — Resource
├── Jobs/
│   ├── GenerateReportsSnapshotsJob.php   # NEW — scheduled daily 01:00
│   └── CleanOldReportSnapshotsJob.php    # NEW — scheduled weekly
└── Providers/ReportsServiceProvider.php  # MODIFIED — register configs, bind interfaces

Modules/Reports/config/
├── acl.php           # NEW
├── tenant_acl.php     # NEW
└── vendor_acl.php     # NEW

Modules/Reports/routes/{admin,tenant,vendor}-api.php  # MODIFIED — wire real routes
Modules/Reports/routes/user-api.php                    # UNCHANGED — confirmed correctly empty

Modules/Reports/tests/Feature/  # NEW — SnapshotGenerationTest, JobResilienceTest, VendorScopingTest
```

**Structure Decision**: No new migrations. Full stack added within
`Modules/Reports`, two concrete generators, two scheduled jobs.
`Modules/Reports/tests` must be added to `phpunit.xml`'s testsuites
(confirmed not currently present).

## Complexity Tracking

*No Constitution Check violations requiring justification.*
