# Implementation Plan: Wallet Module — Implementation

**Branch**: `061-wallet` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/061-wallet/spec.md`

## Summary

Wallet maintains a ledger-derived per-`(tenant, user)` store-credit balance
with a checkout hold/capture/release mechanism, refund-to-credit funding,
and approval-gated admin adjustments. Models/migrations already match the
doc's schema with no confirmed defects; this plan adds the full
Controller→Service→Repository→Contract stack across Admin/Tenant/User
surfaces (no Vendor surface, per the doc's own explicit exclusion), three
new backed enums, and lazy consumption points for Order (`capture()`) and
Refund (`credit()`) — both specced-but-unbuilt in this rollout. This is the
final module in Tier 8.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` (filters already exist) — no new dependency.

**Storage**: MySQL/MariaDB. No new migration — existing `wallet_accounts`, `wallet_ledger_entries`, `wallet_holds` schema is sufficient.

**Testing**: PHPUnit feature tests under `Modules/Wallet/tests/Feature` (registered in `phpunit.xml`), including a dedicated concurrency test for the hold mechanism and a reconciliation-drift test.

**Target Platform**: Existing Laravel API — new Admin/Tenant/User guards; no Vendor guard (confirmed correctly out of scope).

**Performance Goals**: None targeted beyond `DB::transaction()` + `lockForUpdate()` for the hold/capture hot path.

**Constraints**: All money math via `bcmath`. Total active holds against an account must never exceed its actual `balance`. A frozen wallet always accepts credits and always rejects debits/holds. `reconcile()` must never silently auto-correct a drift — flag only.

**Scale/Scope**: One new Contract/Service/Repository set, three new backed enums, ACL configs for two guards (Admin/Tenant; User needs only guard middleware), no new migrations.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — `wallet_accounts.unique(['tenant_id','user_id'])` already correctly prevents cross-tenant balance mixing (confirmed, no fix needed); `tenant_id` always resolved from context.
- **Principle II (Module-First Architecture)** — Full stack; `capture()`/`credit()` are producer-owned contracts for Order/Refund (both specced-but-unbuilt) to consume lazily, mirroring `057`/`058`/`059`/`060`'s established pattern.
- **Principle III (Convention Over Invention)** — New `WalletAccountStatus` (`active`/`frozen`/`closed`), `WalletLedgerEntryType` (`credit`/`debit`), `WalletHoldStatus` (`active`/`captured`/`released`) backed enums with the full standard helper set.
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php`/`tenant_acl.php` registering the doc's permission keys (`wallet.adjust`, `wallet.freeze`, `wallet.reconcile`); no Vendor ACL, confirmed correctly out of scope.
- **Principle V (Migration Discipline)** — No new migration.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,user}/v1/...` prefixes and `<surface>-api.<entity>.<action>` naming.
- **Principle VII (Observability and Testability)** — Feature tests from day one, plus a dedicated concurrency test for the hold mechanism (the highest-risk correctness property in this spec, mirroring `059`'s atomic-redemption test) and a reconciliation-drift test.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/061-wallet/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Wallet/App/
├── Enums/
│   ├── WalletAccountStatus.php      # NEW — active/frozen/closed
│   ├── WalletLedgerEntryType.php    # NEW — credit/debit
│   └── WalletHoldStatus.php         # NEW — active/captured/released
├── Contracts/
│   └── WalletServiceInterface.php   # NEW — hold(), capture(), release(), credit(), debit(), adjust(), approveAdjustment(), freeze(), close(), reconcile()
├── Services/
│   └── WalletService.php            # NEW
├── Repositories/
│   ├── WalletAccountRepository.php       # NEW — extends CustomBaseRepository
│   ├── WalletLedgerEntryRepository.php   # NEW
│   └── WalletHoldRepository.php          # NEW
├── Http/
│   ├── Controllers/
│   │   ├── Admin/WalletController.php       # NEW (reconciliation, read-only cross-tenant)
│   │   ├── Tenant/WalletController.php      # NEW (adjust/approve/freeze/close)
│   │   └── User/WalletController.php        # MODIFIED — real balance/ledger endpoints, replacing the stub
│   └── Requests/Tenant/Wallet/*Request.php  # NEW, with failedValidation() override
├── resources/{Admin,Tenant,User}/Wallet/  # NEW — Resource + Collection
├── Jobs/
│   ├── SweepExpiredWalletHoldsJob.php   # NEW — TTL sweeper for leaked holds
│   └── ReconcileWalletBalancesJob.php   # NEW — scheduled reconciliation across accounts
└── Providers/WalletServiceProvider.php  # MODIFIED — register configs, bind interfaces

Modules/Wallet/config/
├── acl.php           # NEW
└── tenant_acl.php     # NEW

Modules/Wallet/routes/{admin,tenant,user}-api.php  # MODIFIED — wire real routes
Modules/Wallet/routes/vendor-api.php                # UNCHANGED — confirmed correctly empty

Modules/Wallet/tests/Feature/  # NEW — HoldCaptureReleaseTest, FrozenWalletTest, AdjustmentApprovalTest, ReconciliationTest
```

**Structure Decision**: No new migrations. Full stack added within
`Modules/Wallet`; two new scheduled jobs (hold TTL sweep, reconciliation).
`Modules/Wallet/tests` must be added to `phpunit.xml`'s testsuites
(confirmed not currently present).

## Complexity Tracking

*No Constitution Check violations requiring justification.*
