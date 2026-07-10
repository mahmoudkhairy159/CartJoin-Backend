# Implementation Plan: Loyalty Module — Implementation

**Branch**: `060-loyalty` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/060-loyalty/spec.md`

## Summary

Loyalty manages tenant-scoped points programs: delivery-triggered earning
with refund clawback, atomic redemption, tier recalculation, and expiry.
Models/migrations already match the doc's schema (aside from one confirmed
uniqueness defect); this plan adds the full Controller→Service→Repository→
Contract stack across Admin/Tenant/User surfaces, fixes
`loyalty_programs.code`'s tenant-scoping via migration, adds a new
`Pricing\LoyaltyStage` mirroring `059-gift-card`'s `GiftCardStage`, and
resolves the doc's earning-trigger contradiction toward the Business
Feature Brief's more specific delivery-triggered model.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `astrotomic/laravel-translatable` (program translations already exist), `tucker-eric/eloquentfilter` (filters already exist) — no new dependency.

**Storage**: MySQL/MariaDB. One new migration: drop the global unique index on `loyalty_programs.code`, add `unique(['tenant_id', 'code'])`.

**Testing**: PHPUnit feature tests under `Modules/Loyalty/tests/Feature` (registered in `phpunit.xml`), plus a Pricing-side test for the new `LoyaltyStage`, plus a concurrency test for atomic redemption.

**Target Platform**: Existing Laravel API — new Admin/Tenant/User guards; no Vendor guard (confirmed correctly out of scope). Also touches `Modules/Pricing/App/Services/Stages/`.

**Performance Goals**: None targeted beyond `DB::transaction()` + `lockForUpdate()` for the redemption hot path.

**Constraints**: All point math is integer-based (schema uses `bigint`/`integer`, not decimal — points are whole numbers); redemption discount currency math via `bcmath`. Redemption must never allow `points_balance` to go negative under concurrency. Points are never awarded before `delivered`; a refund's clawback is always proportional to the refunded amount, never a blanket full reversal unless the refund is full.

**Scale/Scope**: One migration (uniqueness fix), one new Contract/Service/Repository set, one new backed enum, ACL configs for two guards, one new Pricing stage.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-060-001 directly closes a High-severity per-tenant-uniqueness gap (`loyalty_programs.code` currently blocks cross-tenant code reuse); `loyalty_accounts`'s existing `unique(['tenant_id','user_id'])` already correctly prevents cross-tenant balance mixing (confirmed, no change needed).
- **Principle II (Module-First Architecture)** — Full stack; `awardPoints()`/`revokePoints()` are producer-owned contracts for Order (specced-but-unbuilt) to consume lazily, mirroring `059`'s pattern exactly; `LoyaltyStage` consumes `LoyaltyServiceInterface` from Pricing, mirroring `GiftCardStage`'s relationship to `GiftCardServiceInterface`.
- **Principle III (Convention Over Invention)** — New `LoyaltyTransactionType` (7-value: `earn`/`redeem`/`expire`/`manual_credit`/`manual_debit`/`referral`/`birthday`) backed enum with the full standard helper set.
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php`/`tenant_acl.php` registering the doc's permission keys (`loyalty.program.manage`, `loyalty.tiers.manage`, `loyalty.accounts.view/adjust`, `loyalty.export`); no Vendor ACL, confirmed correctly out of scope.
- **Principle V (Migration Discipline)** — REQ-060-001's migration is additive-safe (index change only) with a working `down()` restoring the global unique constraint.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,user}/v1/...` prefixes and `<surface>-api.<entity>.<action>` naming.
- **Principle VII (Observability and Testability)** — Feature tests from day one, plus a dedicated concurrency test for atomic redemption and a Pricing regression test for the new stage's interaction with `GiftCardStage`/`TaxStage`.

No violations requiring Complexity Tracking justification — REQ-060-001 (High, Principle I) is the sole mandatory schema-touching task.

## Project Structure

### Documentation (this feature)

```text
specs/060-loyalty/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Loyalty/database/migrations/
└── 2026_07_10_xxxxxx_fix_loyalty_programs_code_unique_per_tenant.php  # NEW

Modules/Loyalty/App/
├── Enums/
│   └── LoyaltyTransactionType.php       # NEW — earn/redeem/expire/manual_credit/manual_debit/referral/birthday
├── Contracts/
│   └── LoyaltyServiceInterface.php      # NEW — getOrCreateAccount(), awardPoints(), redeemPoints(), revokePoints(), recalculateTier(), expirePoints()
├── Services/
│   └── LoyaltyService.php               # NEW
├── Repositories/
│   ├── LoyaltyProgramRepository.php     # NEW — extends CustomBaseRepository
│   ├── LoyaltyTierRepository.php        # NEW
│   ├── LoyaltyAccountRepository.php     # NEW
│   └── LoyaltyTransactionRepository.php # NEW
├── Http/
│   ├── Controllers/
│   │   ├── Admin/LoyaltyController.php      # NEW (read-only cross-tenant)
│   │   ├── Tenant/{Program,Tier,Account}Controller.php  # NEW
│   │   └── User/LoyaltyController.php       # MODIFIED — real balance/transactions/redemption endpoints, replacing the stub
│   └── Requests/Tenant/Loyalty{Program,Tier}/*Request.php  # NEW, with failedValidation() override
├── resources/{Admin,Tenant,User}/Loyalty*/  # NEW — Resource + Collection
└── Providers/LoyaltyServiceProvider.php  # MODIFIED — register configs, bind interfaces

Modules/Loyalty/config/
├── acl.php           # NEW
└── tenant_acl.php     # NEW

Modules/Loyalty/routes/{admin,tenant,user}-api.php  # MODIFIED — wire real routes
Modules/Loyalty/routes/vendor-api.php                # UNCHANGED — confirmed correctly empty

Modules/Loyalty/tests/Feature/  # NEW — ProgramCodeUniquenessTest, EarningClawbackTest, AtomicRedemptionTest, TierRecalculationTest

Modules/Pricing/App/Services/Stages/
└── LoyaltyStage.php  # NEW — cart-quote-time redemption preview, positioned after GiftCardStage, before TaxStage

Modules/Pricing/tests/Feature/
└── LoyaltyStageTest.php  # NEW
```

**Structure Decision**: One additive migration (index-only change, safe
`down()`). Full stack added within `Modules/Loyalty`; one new file added to
`Modules/Pricing`. `Modules/Loyalty/tests` must be added to `phpunit.xml`'s
testsuites (confirmed not currently present).

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-060-001 resolves the sole NON-NEGOTIABLE-adjacent Principle I gate concern identified in Compliance Gaps.*
