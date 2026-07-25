# Implementation Plan: Dashboard Module — Implementation

**Branch**: `063-dashboard` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/063-dashboard/spec.md`

## Summary

Dashboard is a 100% scaffold with zero migrations and one out-of-scope stub
route (User guard, contradicting the doc's own Actors table). This plan
adds a `dashboard_widget_snapshots` migration (forward-compatible, not yet
populated by a job in this pass), a widget-registry Contract/Service, and
Controller wiring across Admin/Tenant/Vendor (removing the User surface),
scoped to only the four widgets backed by currently-real data sources
(Inventory, Product, Vendor, SupportTicket) — every other documented widget
returns the doc's own specified explicit "unavailable" shape rather than
being mocked or querying nonexistent tables.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, Laravel's cache facade (already used elsewhere in the codebase) — no new dependency.

**Storage**: MySQL/MariaDB. One new migration: `dashboard_widget_snapshots` (tenant-scoped, per the doc's own schema), created for forward compatibility — not populated by a job in this pass.

**Testing**: PHPUnit feature tests under `Modules/Dashboard/tests/Feature` (registered in `phpunit.xml` if not already present), including a cache-hit query-count assertion.

**Target Platform**: Existing Laravel API — new Admin/Tenant/Vendor guards; User guard route/controller removed.

**Performance Goals**: A cached widget response must not re-run its underlying query within the 5-minute TTL.

**Constraints**: An unavailable widget must always return the same stable shape (`{available: false, reason}`), never a missing key, a 404, or a fabricated value. Every Vendor widget must be dual-scoped.

**Scale/Scope**: One new migration, one new Contract/Service, no new Repository beyond what's needed for the snapshot table (widgets themselves read existing modules' tables directly per Clarifications), ACL configs for three guards.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-063-004 dual-scopes every Vendor widget (`vendor_id` + resolved `tenant_id` + `tenant_vendors.approved`); wrong-scope access returns 404, not 403.
- **Principle II (Module-First Architecture)** — `DashboardService` queries other modules' tables directly for the four in-scope widgets (per Clarifications: Reports isn't a hard dependency, and building a full cross-module contract for a read-only reporting query on already-real tables would be premature abstraction for four widgets) — this is explicitly scoped as a read-only reporting exception, not a precedent for future write-path cross-module queries.
- **Principle III (Convention Over Invention)** — No new enum needed for this pass (widget keys are string constants in the registry, not a fixed enum, since new widgets are expected to be added as Order/Payment/Reports become real later).
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php`/`tenant_acl.php`/`vendor_acl.php` registering `dashboard.show` (and `dashboard.platform-view` for the future cross-tenant aggregate, gated but not built in this pass since it has no real data source yet either).
- **Principle V (Migration Discipline)** — The new `dashboard_widget_snapshots` migration is additive with a working `down()`.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,vendor}/v1/...` prefixes and `<surface>-api.<entity>.<action>` naming.
- **Principle VII (Observability and Testability)** — Feature tests from day one, including the cache-hit/miss query-count assertion (REQ-063-003) and the dual-scoping test (REQ-063-004).

No violations requiring Complexity Tracking justification. Note: REQ-063-002's direct cross-module table reads are a deliberate, narrowly-scoped exception (read-only reporting, four widgets, explicitly not a write path) rather than a Principle II violation in the sense flagged elsewhere in this rollout (e.g. Tax/Currency's audits) — those findings were about a *write-adjacent* consumer bypassing a producer's own service layer for logic the producer already encapsulated; here, no such service-layer logic exists to bypass (Inventory/Product/Vendor/SupportTicket don't expose "aggregate count for dashboard" methods, and building four single-purpose methods across four modules for this one reporting consumer is heavier than the narrow, documented direct-read exception the doc's own Rules section already anticipates ("Reports is not a hard dependency ... early widgets query transactional tables directly with tight indexes")).

## Project Structure

### Documentation (this feature)

```text
specs/063-dashboard/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Dashboard/Database/migrations/
└── 2026_07_10_xxxxxx_create_dashboard_widget_snapshots_table.php   # NEW

Modules/Dashboard/App/
├── Models/
│   └── DashboardWidgetSnapshot.php   # NEW
├── Contracts/
│   └── DashboardServiceInterface.php # NEW — getWidget()
├── Services/
│   └── DashboardService.php          # NEW — widget registry + resolution
├── Http/
│   └── Controllers/
│       ├── Admin/DashboardController.php     # NEW
│       ├── Tenant/DashboardController.php    # NEW
│       └── Vendor/DashboardController.php    # NEW (currently empty vendor-api.php gets real content)
├── resources/{Admin,Tenant,Vendor}/Dashboard/  # NEW — widget response Resource
└── Providers/DashboardServiceProvider.php  # MODIFIED — register configs, bind interface

Modules/Dashboard/App/Http/Controllers/User/DashboardController.php  # REMOVED — out-of-scope stub

Modules/Dashboard/config/
├── acl.php           # NEW
├── tenant_acl.php     # NEW
└── vendor_acl.php     # NEW

Modules/Dashboard/routes/{admin,tenant,vendor}-api.php  # MODIFIED — wire real routes
Modules/Dashboard/routes/user-api.php                    # MODIFIED — emptied (no User surface)

Modules/Dashboard/tests/Feature/  # NEW — WidgetResolutionTest, WidgetCachingTest, VendorScopingTest
```

**Structure Decision**: One new migration (`dashboard_widget_snapshots`,
forward-compatible, unpopulated in this pass). Full stack added within
`Modules/Dashboard`. `Modules/Dashboard/tests` must be added to
`phpunit.xml`'s testsuites (confirmed not currently present).

## Complexity Tracking

*No Constitution Check violations requiring justification.*
