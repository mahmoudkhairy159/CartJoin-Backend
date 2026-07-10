# Implementation Plan: GiftCard Module — Implementation

**Branch**: `059-gift-card` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/059-gift-card/spec.md`

## Summary

GiftCard manages prepaid value instruments redeemable at checkout. Models
and migrations already match the doc's schema (including correct
per-tenant code uniqueness); this plan adds the full
Controller→Service→Repository→Contract stack across Admin/Tenant/User
surfaces (no Vendor surface, per the doc's own explicit exclusion), atomic
concurrency-safe redemption, a new `Pricing\GiftCardStage` so Cart's
existing real quote pipeline can preview a gift-card discount, and lazy
consumption points for Order (redemption) and Refund (store-credit
issuance) — both specced-but-unbuilt in this rollout.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` (filters already exist), Laravel's rate limiter (`RateLimiter` facade, already used elsewhere in the codebase per Auth's 026 audit) — no new external dependency.

**Storage**: MySQL/MariaDB. No new migration — existing `gift_cards`, `gift_card_transactions`, `order_gift_card_redemptions` schema is sufficient.

**Testing**: PHPUnit feature tests under `Modules/GiftCard/tests/Feature` (registered in `phpunit.xml`), plus a Pricing-side test for the new `GiftCardStage`, plus a concurrency test for atomic redemption (simulating parallel requests against the same card).

**Target Platform**: Existing Laravel API — new Admin/Tenant/User guards; no Vendor guard (confirmed correctly out of scope). Also touches `Modules/Pricing/App/Services/Stages/` (new stage) and Cart's pipeline registration.

**Performance Goals**: None targeted beyond `DB::transaction()` + `lockForUpdate()` for the redemption hot path.

**Constraints**: All money math via `bcmath`. Redemption must never allow `current_balance` to go negative under concurrency. The cart-time preview (`GiftCardStage`) must never write a `GiftCardTransaction` row — only `redeem()` at order placement does.

**Scale/Scope**: One new Contract/Service/Repository set, three new backed enums, ACL configs for two guards (Admin/Tenant; User is unauthenticated-balance-check plus authenticated-own-cards, no separate ACL config needed beyond guard middleware), one new Pricing stage, no new migrations.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — `gift_cards`/`gift_card_transactions` already correctly tenant-scoped (`unique(['tenant_id','code'])` confirmed correct, no fix needed, unlike Tax's 054 finding); `tenant_id` always resolved from context.
- **Principle II (Module-First Architecture)** — Full stack; `redeem()`/`issueStoreCredit()` are producer-owned contracts for Order/Refund (both specced-but-unbuilt) to consume lazily, mirroring `057`'s pattern; `GiftCardStage` consumes `GiftCardServiceInterface` from Pricing, mirroring Tax's (054) `TaxResolverInterface` relationship exactly.
- **Principle III (Convention Over Invention)** — New `GiftCardType` (`purchased`/`store_credit`/`promotional`), `GiftCardStatus` (`active`/`depleted`/`expired`/`cancelled`), `GiftCardTransactionType` (`credit`/`debit`/`expiry_debit`) backed enums with the full standard helper set.
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php`/`tenant_acl.php` registering the doc's permission keys (`gift_cards.show/create/cancel/grant_store_credit/export`); no Vendor ACL, confirmed correctly out of scope.
- **Principle V (Migration Discipline)** — No new migration.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,user}/v1/...` prefixes and `<surface>-api.<entity>.<action>` naming.
- **Principle VII (Observability and Testability)** — Feature tests from day one, plus a dedicated concurrency test for atomic redemption (the highest-risk correctness property in this spec) and a Pricing regression test for the new stage.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/059-gift-card/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/GiftCard/App/
├── Enums/
│   ├── GiftCardType.php                # NEW — purchased/store_credit/promotional
│   ├── GiftCardStatus.php               # NEW — active/depleted/expired/cancelled
│   └── GiftCardTransactionType.php      # NEW — credit/debit/expiry_debit
├── Contracts/
│   └── GiftCardServiceInterface.php     # NEW — generate(), validate(), redeem(), issueStoreCredit(), cancel(), getBalance()
├── Services/
│   └── GiftCardService.php              # NEW
├── Repositories/
│   ├── GiftCardRepository.php           # NEW — extends CustomBaseRepository
│   └── GiftCardTransactionRepository.php # NEW
├── Http/
│   ├── Controllers/
│   │   ├── Admin/GiftCardController.php     # NEW (read-only cross-tenant)
│   │   ├── Tenant/GiftCardController.php    # NEW (issue/void/liability/export)
│   │   └── User/GiftCardController.php      # MODIFIED — real balance-check/apply-at-checkout endpoints, replacing the stub
│   └── Requests/Tenant/GiftCard/*Request.php  # NEW, with failedValidation() override
├── resources/{Admin,Tenant,User}/GiftCard/  # NEW — Resource + Collection
└── Providers/GiftCardServiceProvider.php  # MODIFIED — register configs, bind interfaces

Modules/GiftCard/config/
├── acl.php           # NEW
└── tenant_acl.php     # NEW

Modules/GiftCard/routes/{admin,tenant,user}-api.php  # MODIFIED — wire real routes
Modules/GiftCard/routes/vendor-api.php                # UNCHANGED — confirmed correctly empty

Modules/GiftCard/tests/Feature/  # NEW — CodeGenerationTest, AtomicRedemptionTest, StoreCreditTest, LiabilityReportTest

Modules/Pricing/App/Services/Stages/
└── GiftCardStage.php  # NEW — cart-quote-time discount preview, positioned after CouponStage, before TaxStage

Modules/Pricing/tests/Feature/
└── GiftCardStageTest.php  # NEW
```

**Structure Decision**: No new migrations. Full stack added within
`Modules/GiftCard`; one new file added to `Modules/Pricing` (the missing
sibling stage). `Modules/GiftCard/tests` must be added to `phpunit.xml`'s
testsuites (confirmed not currently present).

## Complexity Tracking

*No Constitution Check violations requiring justification.*
