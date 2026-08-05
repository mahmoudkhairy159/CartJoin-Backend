# Implementation Plan: Commission Module — Implementation

**Branch**: `057-commission` | **Date**: 2026-08-05 (re-plan) | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/057-commission/spec.md` and the
feature brief in `prompt.md`

## Summary

Build the full commission engine: deterministic rule resolution
(product → category → vendor → tenant-wide by priority-then-specificity,
then the `tenant_vendors` contract, then the Settings platform default),
a policy-driven commission base built from frozen order-item snapshots,
`bcmath` calculation at scale 2, an immutable per-order-item snapshot written
on `OrderConfirmed` with database-backed idempotency, proportional
append-only reversal driven through Refund's already-shipped
`commission.refund-clawback` port, manual adjustments, settlement queries with
settled-row immutability, and Tenant/Vendor/Admin API surfaces with per-guard
ACL. Three Commission-owned migrations extend the existing tables so every
figure carries its own evidence. The stray User surface is removed.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change).

**Primary Dependencies**: `nwidart/laravel-modules`,
`prettus/laravel-repository` (via `Modules\BaseModule`'s
`CustomBaseRepository`), `tucker-eric/eloquentfilter` (filters exist),
`bcmath` (already used throughout Refund/Pricing). **No new Composer
dependency.**

**Storage**: MySQL/MariaDB. **Three new migrations** — `commission_rules`
(+`product_id`, indexes), `order_item_commissions` (+base/rule-snapshot/
source/trace/currency/status/settled_at, `commission_percentage` → nullable,
`UNIQUE (tenant_id, order_item_id)`), `commission_adjustments`
(+order/item/refund/commission links, type, currency, metadata,
`UNIQUE (refund_id, order_item_id)`). All three touch only Commission's own
tables. This **supersedes** the previous plan's "no new migration" claim.

**Testing**: PHPUnit feature + unit tests under `Modules/Commission/tests`.
The suite must be registered in `phpunit.xml` — it is currently absent, so
tests would not run otherwise.

**Target Platform**: Existing Laravel API. New Admin/Tenant/Vendor surfaces;
the User surface is deleted.

**Performance Goals**: resolution is a single indexed query per
`(tenant, vendor, product, category)` tuple over
`(tenant_id, status, priority)`; capture is one transaction per order item;
settlement aggregation is two indexed `SUM`s. Reports and vendor statements
run as queued jobs on the `exports` queue.

**Constraints**: `bcmath` only, never floats; scale 2, half-up; historical
rows are append-only; preview and capture must share one code path; the
Refund port signature (`commission.refund-clawback` → `handle(Refund)`) is
fixed by shipped code and must not be changed; `OrderConfirmed` fires inside
a transaction, so the capture listener must be after-commit.

**Scale/Scope**: ~55–65 new files inside `Modules/Commission`, 3 migrations,
1 one-key addition to Settings' registry, 1 line in `phpunit.xml`, plus
documentation corrections. No other module's code is modified.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-checked after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-057-023 enforces `tenant_id` from context at every layer; REQ-057-019 dual-scopes vendor reads behind the existing `ResolveVendorTenantMiddleware` (404, not 403); rule scope references are tenant-validated at write time (REQ-057-001) because the database cannot express that cross-table constraint. Queued listeners/jobs re-resolve tenant context from the database (REQ-057-023).
- **Principle II (Module-First Architecture)** — `Controller → ServiceInterface → Service → Repository → Model` throughout, with the calculation domain decomposed into resolver/base-builder/calculator/actions behind a thin façade. Commission is the **producer** of `CommissionServiceInterface`; it fills Refund's existing consumer-side port rather than asking a shipped module to depend on it. Cross-module reads go through interfaces (`PlatformSettingServiceInterface`) or documented soft references, never another module's Service internals.
- **Principle III (Convention Over Invention)** — seven backed enums with the standard helper set; string backing for the existing ENUM columns, int backing for new tinyint columns (Refund/Vendor precedent); `bcmath` house style copied from `RefundService`; `CustomBaseRepository`/`BaseService` inheritance; `ApiResponseTrait` envelopes; `failedValidation()` overrides on every Form Request; EloquentFilter for list filtering.
- **Principle IV (Layered Guards and RBAC)** — new `config/acl.php`, `tenant_acl.php`, `vendor_acl.php` with `lang/{en,ar}` keys; one permission per middleware entry; vendor surface is read-only by construction (no write routes exist) *and* by service-layer rejection.
- **Principle V (Migration Discipline)** — three migrations, each with a working `down()`; no soft deletes (rules deactivate); Commission-owned tables only; no MySQL ENUM widening (new state columns are tinyint).
- **Principle VI (API Surface Consistency)** — `api/{admin,tenant,vendor}/v1/...` prefixes, `<surface>-api.<entity>.<action>` route names, `{data, success, statusCode, message}` envelope, `Base{Entity}Resource` + `{Entity}Resource` + `{Entity}Collection`.
- **Principle VII (Observability and Testability)** — tests from day one across resolution, calculation, capture idempotency, reversal caps and concurrency, authorization, and settlement integrity; skipped lines and unbound ports log with context rather than failing silently or loudly.

**Note on a deliberate deviation**: `prompt.md` asks for
`CommissionService::reverse($refund)` to be *the* refund entry point. Refund's
shipped code calls `commission.refund-clawback` → `handle()`. We implement
both — the port is the wiring, `reverse()` is the interface method it
delegates to — rather than editing a shipped financial module. Recorded under
Clarifications in spec.md; no Complexity Tracking entry needed (it reduces
coupling rather than adding an abstraction layer).

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/057-commission/
├── spec.md
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/api-contracts.md
├── checklists/requirements.md
└── tasks.md
```

### Source Code (repository root)

```text
Modules/Commission/
├── App/
│   ├── Contracts/
│   │   ├── CommissionServiceInterface.php          # NEW — façade contract
│   │   └── CommissionClawbackPortInterface.php     # NEW — handle(Refund): void
│   ├── DTOs/
│   │   ├── ResolvedRate.php                        # NEW (readonly)
│   │   ├── CommissionBase.php                      # NEW (readonly)
│   │   ├── CalculatedCommission.php                # NEW (readonly)
│   │   ├── ReversalPlan.php                        # NEW (readonly)
│   │   └── CommissionAdjustmentData.php            # NEW (readonly)
│   ├── Enums/
│   │   ├── CommissionRuleType.php                  # NEW (string-backed)
│   │   ├── CommissionRuleStatus.php                # NEW (string-backed)
│   │   ├── CommissionRuleScope.php                 # NEW (string-backed + specificity)
│   │   ├── CommissionStatus.php                    # NEW (int-backed)
│   │   ├── CommissionAdjustmentType.php            # NEW (int-backed)
│   │   ├── CommissionResolutionSource.php          # NEW (string-backed)
│   │   └── TaxTreatment.php                        # NEW (string-backed)
│   ├── Exceptions/                                 # NEW — 8 domain exceptions
│   ├── Support/
│   │   ├── CommissionMath.php                      # NEW — bcmath scale-2 half-up helpers
│   │   └── CommissionPolicy.php                    # NEW — shipping/tax/rounding policy reader
│   ├── Resolvers/CommissionRuleResolver.php        # NEW
│   ├── Builders/CommissionBaseBuilder.php          # NEW
│   ├── Calculators/CommissionCalculator.php        # NEW
│   ├── Actions/
│   │   ├── CreateOrderItemCommissionAction.php     # NEW
│   │   ├── ReverseCommissionAction.php             # NEW
│   │   └── CreateCommissionAdjustmentAction.php    # NEW
│   ├── Queries/
│   │   ├── CommissionSettlementQuery.php           # NEW
│   │   ├── CommissionByVendorQuery.php             # NEW
│   │   ├── CommissionByCategoryQuery.php           # NEW
│   │   ├── MarketplaceTakeRateQuery.php            # NEW
│   │   ├── ClawbackRatioQuery.php                  # NEW
│   │   └── VendorStatementQuery.php                # NEW
│   ├── Services/
│   │   ├── CommissionService.php                   # NEW — façade only
│   │   ├── CommissionRuleService.php               # NEW — rule CRUD + integrity guards
│   │   └── CommissionPreviewService.php            # NEW
│   ├── Ports/RefundClawbackHandler.php             # NEW — bound to 'commission.refund-clawback'
│   ├── Repositories/
│   │   ├── CommissionRuleRepository.php            # NEW — extends CustomBaseRepository
│   │   ├── OrderItemCommissionRepository.php       # NEW — incl. whereOwnedByVendor()
│   │   └── CommissionAdjustmentRepository.php      # NEW
│   ├── Listeners/OnOrderConfirmedListener.php      # NEW — queued, afterCommit
│   ├── Jobs/ExportVendorStatementJob.php           # NEW — 'exports' queue
│   ├── Events/{OrderItemCommissionCreated,CommissionReversed,CommissionAdjustmentCreated}.php  # NEW
│   ├── Filters/                                    # EXISTING — extended for new columns
│   ├── Models/{CommissionRule,OrderItemCommission,CommissionAdjustment}.php  # MODIFIED — casts, relations, fillable
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Admin/{CommissionController,CommissionAdjustmentController}.php   # NEW
│   │   │   ├── Tenant/{CommissionRuleController,CommissionController,CommissionAdjustmentController}.php  # NEW
│   │   │   ├── Vendor/{CommissionController,CommissionAdjustmentController}.php  # NEW (read-only)
│   │   │   └── User/CommissionController.php       # REMOVED
│   │   ├── Requests/{Admin,Tenant}/…               # NEW — with failedValidation() overrides
│   │   └── Resources/{Admin,Tenant,Vendor}/…       # NEW — Base/Detail/Collection per entity
│   └── Providers/CommissionServiceProvider.php     # MODIFIED — configs, bindings, port key
├── config/{config.php,acl.php,tenant_acl.php,vendor_acl.php}   # config.php MODIFIED, rest NEW
├── lang/{en,ar}/app.php                            # NEW
├── Database/migrations/                            # 3 NEW migrations
├── Database/factories/                             # NEW — 3 factories for tests
├── routes/{admin,tenant,vendor}-api.php            # MODIFIED — real routes
├── routes/user-api.php                             # MODIFIED — emptied
└── tests/{Unit,Feature}/                           # NEW

Modules/Settings/config/settings_registry.php       # MODIFIED — one platform key
phpunit.xml                                         # MODIFIED — Commission testsuite
documentation/modules/commission.md                 # MODIFIED — drift corrections
```

**Structure Decision**: the calculation domain is decomposed into
resolver/builder/calculator/actions/queries rather than concentrated in one
service, per `prompt.md`'s explicit instruction that `CommissionService` must
not become a god class. Directory names follow the capitalized convention
used by newer modules. `Modules/Refund` and `Modules/Order` are **not**
modified — the only file touched outside Commission is Settings' registry
(one key) and `phpunit.xml` (one line).

## Phase Gates

| Gate | Condition |
|---|---|
| Phase 0 → 1 | research.md decisions R1–R11 recorded and consistent with the code as of 2026-08-05 ✔ |
| Phase 1 → 2 | data-model.md's three migrations reviewed for `down()` correctness and index coverage; no other module's table touched ✔ |
| Phase 2 → 3 | Resolution + calculation unit tests green before any controller exists (the engine is the risk, not the routes) |
| Phase 3 → 4 | Capture idempotency proven by the database constraint, not only by an application check |
| Phase 4 → 5 | Reversal cap proven under concurrency before the module is wired to Refund's port |
| Ship | Full Commission suite green, `pint` clean, quickstart scenarios executed, docs corrected |

## Complexity Tracking

*No Constitution Check violations requiring justification.* The one
deviation from `prompt.md` (clawback port name) is documented in
Clarifications and reduces coupling rather than adding an abstraction.
