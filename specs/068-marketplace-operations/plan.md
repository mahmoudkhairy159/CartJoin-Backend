# Implementation Plan: MarketplaceOperations Module — Implementation

**Branch**: `068-marketplace-operations` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/068-marketplace-operations/spec.md`

## Summary

MarketplaceOperations orchestrates product moderation, SLA tracking, and
dispute resolution on top of already-real modules (Product, Vendor,
SupportTicket). This plan adds three new migrations
(`moderation_queue_items`, `marketplace_disputes`, `sla_breach_logs`), a
full Controller→Service→Repository→Contract stack, respects the
already-real `tenant_settings.vendor_product_auto_publish` config, and
consumes `Refund`'s specced-but-unbuilt `RefundServiceInterface` lazily for
the one sub-workflow that genuinely depends on it.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` — no new dependency.

**Storage**: MySQL/MariaDB. Three new migrations: `moderation_queue_items`, `marketplace_disputes`, `sla_breach_logs`.

**Testing**: PHPUnit feature tests under `Modules/MarketplaceOperations/tests/Feature` (registered in `phpunit.xml`), including an optimistic-locking concurrency test and an SLA-breach idempotency test.

**Target Platform**: Existing Laravel API — Admin/Tenant/Vendor guards; User surface removed (doc's own Guards header never lists it).

**Performance Goals**: None targeted beyond standard indexed lookups.

**Constraints**: `moderation_queue_items`/`marketplace_disputes` status transitions must use optimistic locking. `tenant_settings.vendor_product_auto_publish` must be checked before a queue item is even created, not after. An SLA breach must never be logged twice for the same item.

**Scale/Scope**: Three new migrations, one new Contract/Service/Repository set, three new backed enums, one scheduled SLA job, ACL configs for three guards.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-068-006 dual-scopes every Vendor Admin visibility request (`vendor_id` + resolved `tenant_id` + `tenant_vendors.approved`); wrong-scope access returns 404, not 403. Platform Admin's cross-tenant bulk actions are explicitly, deliberately unscoped by design (per the doc's own workflow), gated behind a distinct permission.
- **Principle II (Module-First Architecture)** — Full stack; dispute resolution's refund-triggering consumes `Refund`'s specced-but-unbuilt `RefundServiceInterface` lazily via `FeatureUnavailableException`, mirroring `057`/`058`/`059`/`060`/`061`'s established pattern; product moderation reads `tenant_settings` and calls `Product`'s real service directly (a real, hard dependency).
- **Principle III (Convention Over Invention)** — New `ModerationStatus` (`pending`/`approved`/`rejected`/`escalated`), `DisputeStatus`, `DisputeResolutionType` (`refund`/`replacement`/`dismissed`) backed enums with the full standard helper set.
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php`/`tenant_acl.php`/`vendor_acl.php` registering `marketplace.moderate`, `marketplace.disputes.manage`, `marketplace.sla.view`, `marketplace.vendors.bulk-suspend`.
- **Principle V (Migration Discipline)** — Three new additive migrations, each with a working `down()`.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,vendor}/v1/marketplace/...` prefixes.
- **Principle VII (Observability and Testability)** — Feature tests from day one, including the optimistic-locking concurrency test (REQ-068-004, the highest-risk correctness property in this spec) and the SLA-breach idempotency test.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/068-marketplace-operations/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/MarketplaceOperations/Database/migrations/
├── 2026_07_10_xxxxxx_create_moderation_queue_items_table.php   # NEW
├── 2026_07_10_xxxxxy_create_marketplace_disputes_table.php     # NEW
└── 2026_07_10_xxxxxz_create_sla_breach_logs_table.php          # NEW

Modules/MarketplaceOperations/App/
├── Enums/
│   ├── ModerationStatus.php          # NEW
│   ├── DisputeStatus.php              # NEW
│   └── DisputeResolutionType.php      # NEW — refund/replacement/dismissed
├── Contracts/
│   └── MarketplaceOperationsServiceInterface.php  # NEW — submitForModeration(), approve(), reject(), resolveDispute(), bulkSuspendVendor()
├── Services/
│   └── MarketplaceOperationsService.php  # NEW
├── Repositories/
│   ├── ModerationQueueItemRepository.php  # NEW — extends CustomBaseRepository
│   ├── MarketplaceDisputeRepository.php   # NEW
│   └── SlaBreachLogRepository.php         # NEW
├── Jobs/
│   └── CheckModerationSlaJob.php      # NEW — scheduled
├── Http/
│   └── Controllers/
│       ├── Admin/{ModerationQueueController,DisputeController}.php    # NEW
│       ├── Tenant/{ModerationQueueController,DisputeController}.php   # NEW
│       └── Vendor/{ModerationStatusController,DisputeController}.php  # NEW (read-only)
├── resources/{Admin,Tenant,Vendor}/{ModerationQueueItem,MarketplaceDispute}/  # NEW — Resource
└── Providers/MarketplaceOperationsServiceProvider.php  # MODIFIED — register configs, bind interface

Modules/MarketplaceOperations/App/Http/Controllers/User/MarketplaceOperationsController.php  # REMOVED — out-of-scope stub

Modules/MarketplaceOperations/config/
├── acl.php           # NEW
├── tenant_acl.php     # NEW
└── vendor_acl.php     # NEW

Modules/MarketplaceOperations/routes/{admin,tenant,vendor}-api.php  # MODIFIED — wire real routes
Modules/MarketplaceOperations/routes/user-api.php                    # MODIFIED — emptied (no User surface)

Modules/MarketplaceOperations/tests/Feature/  # NEW — ModerationQueueTest, SlaBreachTest, DisputeResolutionTest, OptimisticLockingTest, BulkVendorSuspensionTest, VendorScopingTest
```

**Structure Decision**: Three new migrations for this module's own three
entities. Full stack added within `Modules/MarketplaceOperations`, reading
`tenant_settings` and calling `Product`/`Vendor`/`SupportTicket`'s real
services directly, and `Refund`'s port lazily. `Modules/MarketplaceOperations/tests`
must be added to `phpunit.xml`'s testsuites (confirmed not currently
present).

## Complexity Tracking

*No Constitution Check violations requiring justification.*
