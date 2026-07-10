# Implementation Plan: SettlementPayout Module — Implementation

**Branch**: `058-settlement-payout` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/058-settlement-payout/spec.md`

## Summary

SettlementPayout aggregates a vendor's revenue/commission/refund/adjustment
activity into period settlements and executes payouts against verified
payout accounts. Models/migrations already match the doc's schema; this
plan adds the full Controller→Service→Repository→Contract stack (removing
the stray out-of-scope User controller), new `SettlementStatus`/
`PayoutStatus` enums, hard-binds Vendor's real `VendorPayoutAccountServiceInterface`,
lazily consumes Commission's (057) specced-but-unbuilt `CommissionServiceInterface`,
and resolves the doc's `approved`-vs-schema state-machine contradiction by
treating approval as an action, not a new persisted status.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` (filters already exist) — no new dependency.

**Storage**: MySQL/MariaDB. No new migration — existing `settlements`, `settlement_lines`, `payouts`, `payout_events` schema is sufficient (confirmed no `approved` column/value needed per Clarifications).

**Testing**: PHPUnit feature tests under `Modules/SettlementPayout/tests/Feature` (registered in `phpunit.xml`).

**Target Platform**: Existing Laravel API — new Admin/Tenant/Vendor guards; no User guard (removes the out-of-scope stub).

**Performance Goals**: None targeted beyond standard indexed lookups already present on the existing tables.

**Constraints**: All money math via `bcmath`. A closed/paid settlement's stored totals must never change after the fact (REQ-058-004) — late adjustments always land in a new settlement, never an edit to an existing one.

**Scale/Scope**: One new Contract/Service/Repository set, two new backed enums, ACL configs for three guards, no new migrations. One hard cross-module dependency (Vendor's real `VendorPayoutAccountServiceInterface`), one lazy cross-module dependency (Commission's specced-but-unbuilt `CommissionServiceInterface`).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-058-006 dual-scopes every Vendor Admin read (`vendor_id` + resolved `tenant_id` + `tenant_vendors.approved`); wrong-scope access returns 404, not 403.
- **Principle II (Module-First Architecture)** — Full stack; `generateSettlement()` consumes Commission's specced-but-unbuilt `CommissionServiceInterface` lazily via `FeatureUnavailableException` (mirrors `053`'s Refund consumption); `execute()`'s payout-account gate calls Vendor's real `VendorPayoutAccountServiceInterface` directly (mirrors `053`'s Inventory consumption — a genuinely-real producer, hard-bound).
- **Principle III (Convention Over Invention)** — New `SettlementStatus` (`open`/`closed`/`paid`/`disputed`) and `PayoutStatus` (`pending`/`processing`/`paid`/`failed`/`cancelled`) backed enums with the full standard helper set.
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php`/`tenant_acl.php`/`vendor_acl.php` registering the doc's permission keys (`settlements.*`, `payouts.show`, `payouts.reconcile`); no User guard, correcting the current out-of-scope stub.
- **Principle V (Migration Discipline)** — No new migration; existing schema is sufficient per the Clarifications resolution (approval is an action, not a new enum value).
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,vendor}/v1/...` prefixes and `<surface>-api.<entity>.<action>` naming.
- **Principle VII (Observability and Testability)** — Feature tests from day one for settlement generation reproducibility, payout-account gating, idempotent payout-event processing, and late-adjustment carry-forward.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/058-settlement-payout/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/SettlementPayout/App/
├── Enums/
│   ├── SettlementStatus.php            # NEW — open/closed/paid/disputed
│   └── PayoutStatus.php                 # NEW — pending/processing/paid/failed/cancelled
├── Contracts/
│   ├── SettlementPayoutServiceInterface.php  # NEW — generateSettlement(), approve(), execute(), recordPayoutEvent()
│   └── Exceptions/FeatureUnavailableException.php  # NEW — for lazy Commission consumption
├── Services/
│   └── SettlementPayoutService.php     # NEW
├── Repositories/
│   ├── SettlementRepository.php         # NEW — extends CustomBaseRepository
│   ├── SettlementLineRepository.php     # NEW
│   ├── PayoutRepository.php             # NEW
│   └── PayoutEventRepository.php        # NEW
├── Http/
│   ├── Controllers/
│   │   ├── Admin/PayoutController.php           # NEW (reconciliation, read-only)
│   │   ├── Tenant/SettlementController.php      # NEW (generate/approve)
│   │   ├── Tenant/PayoutController.php          # NEW (execute/record)
│   │   └── Vendor/SettlementPayoutController.php  # NEW (read-only)
│   └── Requests/Tenant/Settlement/*Request.php  # NEW, with failedValidation() override
├── resources/{Admin,Tenant,Vendor}/{Settlement,Payout}/  # NEW — Resource + Collection
└── Providers/SettlementPayoutServiceProvider.php  # MODIFIED — register configs, bind interfaces

Modules/SettlementPayout/App/Http/Controllers/User/SettlementPayoutController.php  # REMOVED — out-of-scope stub

Modules/SettlementPayout/config/
├── acl.php           # NEW
├── tenant_acl.php     # NEW
└── vendor_acl.php     # NEW

Modules/SettlementPayout/routes/{admin,tenant,vendor}-api.php  # MODIFIED — wire real routes
Modules/SettlementPayout/routes/user-api.php                    # MODIFIED — emptied (no User surface)

Modules/SettlementPayout/tests/Feature/  # NEW — SettlementGenerationTest, PayoutApprovalTest, PayoutEventIdempotencyTest, LateAdjustmentTest, VendorScopingTest
```

**Structure Decision**: No new migrations. Full stack added within
`Modules/SettlementPayout`; the stray User controller/route file is removed.
`Modules/SettlementPayout/tests` must be added to `phpunit.xml`'s testsuites
(confirmed not currently present).

## Complexity Tracking

*No Constitution Check violations requiring justification.*
