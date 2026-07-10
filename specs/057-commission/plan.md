# Implementation Plan: Commission Module — Implementation

**Branch**: `057-commission` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/057-commission/spec.md`

## Summary

Commission calculates marketplace revenue cuts: deterministic rate
resolution (vendor rule → tenant-default rule → `tenant_vendors.
commission_percentage` → platform config default), an immutable per-order-item
commission snapshot, and refund-triggered clawback adjustments. Models and
migrations already match the doc's schema; this plan adds the full
Controller→Service→Repository→Contract stack across Admin/Tenant/Vendor
surfaces (removing the stray, out-of-scope User controller stub), new
`CommissionRuleType`/`CommissionRuleStatus` enums, and corrects the doc's
stale namespace header.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` (filters already exist) — no new dependency.

**Storage**: MySQL/MariaDB. No new migration — existing `commission_rules`, `order_item_commissions`, `commission_adjustments` schema is sufficient (confirmed no `product_id` column needed per Clarifications).

**Testing**: PHPUnit feature tests under `Modules/Commission/tests/Feature` (registered in `phpunit.xml`).

**Target Platform**: Existing Laravel API — new Admin/Tenant/Vendor guards for Commission; no User guard (removes the out-of-scope stub controller).

**Performance Goals**: None targeted beyond standard indexed lookups already present on the existing tables.

**Constraints**: All money math via `bcmath`, matching the project-wide convention; `calculate()` must be idempotent per order item; `reverse()` must never edit the original `OrderItemCommission` row.

**Scale/Scope**: One new Contract/Service/Repository set, two new backed enums, ACL configs for three guards (Admin/Tenant/Vendor), no new migrations.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-057-005 dual-scopes every Vendor Admin read (`vendor_id` + resolved `tenant_id` + `tenant_vendors.approved`); wrong-scope access returns 404, not 403, per the established pattern.
- **Principle II (Module-First Architecture)** — Full Controller→Service→Repository→Contract stack; `reverse()` consumes Refund's specced-but-unbuilt `RefundServiceInterface` lazily (consumer-owned expectation via `FeatureUnavailableException`, mirroring `053`), while `calculate()`/`resolveRate()` are exposed as a producer-owned contract for Order/Payment to call directly once built (mirrors Tax's `054` `TaxResolverInterface` shape).
- **Principle III (Convention Over Invention)** — New `CommissionRuleType` (`percentage`/`fixed`) and `CommissionRuleStatus` (`active`/`inactive`) backed enums with the full standard helper set, closing the Compliance Gap.
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php`/`tenant_acl.php`/`vendor_acl.php` registering the doc's permission keys (`commission-rules.*`, `commissions.show`, `commission-adjustments.create`); no User guard, correcting the current out-of-scope stub.
- **Principle V (Migration Discipline)** — No new migration; existing schema is sufficient per REQ-057-001 through 004 and the Clarifications resolution.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,vendor}/v1/...` prefixes and `<surface>-api.<entity>.<action>` naming.
- **Principle VII (Observability and Testability)** — Feature tests from day one for rate resolution, snapshot immutability/idempotency, clawback math, and vendor dual-scoping.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/057-commission/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Commission/App/
├── Enums/
│   ├── CommissionRuleType.php          # NEW — percentage/fixed
│   └── CommissionRuleStatus.php        # NEW — active/inactive
├── Contracts/
│   └── CommissionServiceInterface.php  # NEW — resolveRate(), calculate(), reverse(), recordAdjustment()
├── Services/
│   └── CommissionService.php           # NEW
├── Repositories/
│   ├── CommissionRuleRepository.php    # NEW — extends CustomBaseRepository
│   ├── OrderItemCommissionRepository.php  # NEW
│   └── CommissionAdjustmentRepository.php # NEW
├── Http/
│   ├── Controllers/
│   │   ├── Admin/CommissionRuleController.php   # NEW
│   │   ├── Tenant/CommissionRuleController.php  # NEW (+ preview action)
│   │   └── Vendor/CommissionController.php      # NEW (read-only)
│   └── Requests/{Admin,Tenant}/CommissionRule/*Request.php  # NEW, with failedValidation() override
├── resources/{Admin,Tenant,Vendor}/CommissionRule|Commission/  # NEW — Resource + Collection
└── Providers/CommissionServiceProvider.php  # MODIFIED — register configs, bind interfaces

Modules/Commission/App/Http/Controllers/User/CommissionController.php  # REMOVED — out-of-scope stub, no User surface in the doc

Modules/Commission/config/
├── acl.php           # NEW
├── tenant_acl.php     # NEW
└── vendor_acl.php     # NEW

Modules/Commission/routes/{admin,tenant,vendor}-api.php  # MODIFIED — wire real routes
Modules/Commission/routes/user-api.php                   # MODIFIED — emptied (no User surface)

Modules/Commission/tests/Feature/  # NEW — RateResolutionTest, CommissionSnapshotTest, ClawbackTest, VendorScopingTest
```

**Structure Decision**: No new migrations. Full stack added within
`Modules/Commission`; the stray User controller/route file is removed rather
than built out, since the doc defines no User-facing Commission capability.
`Modules/Commission/tests` must be added to `phpunit.xml`'s testsuites
(confirmed not currently present).

## Complexity Tracking

*No Constitution Check violations requiring justification.*
