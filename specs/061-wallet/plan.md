# Implementation Plan: Wallet (Store Credit)

**Branch:** `061-wallet` | **Date:** 2026-08-06 | **Spec:** [spec.md](spec.md)

**Input:** Feature specification from `/specs/061-wallet/spec.md`

## Summary

Replace the unsafe Wallet scaffold with a tenant/currency-scoped immutable
store-credit ledger, cached posted/held projections, atomic checkout holds,
wallet-only and mixed-tender Order integration, successful Refund credit and
restoration, maker-checker adjustments, lifecycle controls, reconciliation,
liability reporting, audit, notifications, and queued exports.

Implementation uses new reversible corrective migrations; positive integer-
backed enums; decimal-string/bcmath money; repositories that centralize manual
tenant scoping; producer-owned Wallet checkout/refund contracts; row-locked
financial services; exact source/idempotency keys; and after-commit events/jobs.
The original scaffold migrations remain untouched.

## Technical Context

**Language/Version:** PHP ^8.2 with `declare(strict_types=1);`; Laravel 12

**Primary Dependencies:** `nwidart/laravel-modules`,
`prettus/l5-repository`, `tucker-eric/eloquentfilter`, existing JWT/custom ACL,
Currency/User/Tenant/Cart/Order/Payment/Refund/Notification modules; no new
Composer package

**Storage:** Shared MySQL database; SQLite in-memory tests; `DECIMAL(10,2)` money;
positive `tinyInteger` enums; tenant-aware unique/index constraints

**Testing:** PHPUnit 11; module suite under `Modules/Wallet/tests`; suite must be
registered in `phpunit.xml`; tests are written during implementation but not run
without explicit user confirmation

**Target Platform:** Existing Laravel API and queue/scheduler workers; Octane-
safe stateless services

**Project Type:** API-first Laravel modular monolith

**Performance Goals:** balance/list endpoints p95 below 500 ms under normal
project load; hold/capture critical transaction bounded to one account row and
one hold; expiry/reconciliation/export work chunked and queued

**Constraints:** no floats; no unscoped tenant query; wrong tenant is 404; no
negative/over-held account; no external zero-value gateway call; no silent
reconciliation correction; no cross-module model access from Order/Refund;
financial history retained; no vendor surface

**Scale/Scope:** nine Wallet entities, six primary service contracts, three API
surfaces, five jobs, producer-owned Order/Refund integration ports, and focused
edits in Order/Refund/SettlementPayout plus documentation/Postman configuration

## Constitution Check

*GATE: Passed before research and re-checked after design.*

### Principle I — Tenant Isolation Is Non-Negotiable: PASS

- Every Wallet entity contains `tenant_id`; currency-bearing entities also
  repeat `currency_id` for direct validation.
- Repository methods require resolved tenant context and centralize predicates.
- Customer ownership adds `user_id`; vendor surface remains absent.
- Tenant IDs are included in unique keys, idempotency/source keys, jobs, locks,
  cache/export paths, audit, and metrics.
- Wrong-tenant IDs return 404 and have explicit negative tests.

### Principle II — Module-First Architecture: PASS

- Wallet owns all Wallet business logic and producer-owned contracts.
- Controllers depend only on service interfaces.
- Services use concrete Wallet repositories that extend the project base
  repository; interfaces are bound by `WalletServiceProvider`.
- Order and Refund integrate through Wallet contracts/events, not Wallet models.
- No root `app/` business logic is added.

### Principle III — Convention Over Invention: PASS

- API envelopes, Form Request 422 behavior, resources/collections,
  EloquentFilter, translations, enums, strict types, and bcmath match project
  conventions.
- Loyalty, GiftCard, Refund, and SettlementPayout are concrete pattern sources.

### Principle IV — Layered Guards and RBAC: PASS

- Admin and Tenant routes use guard plus exact ACL middleware.
- Customer routes use `auth:user-api` plus tenant/user ownership.
- `config/acl.php` and `config/tenant_acl.php` are registered.
- No vendor routes or `vendor_acl.php` are introduced.

### Principle V — Migration Discipline: PASS

- Original migrations are retained; all corrections use new reversible module-
  scoped migrations.
- Native enums are migrated to positive tiny integers.
- Every Wallet `tenant_id` foreign key cascades as mandated; user/account/order/
  refund/source relationships use retention-safe restrict/null semantics.
- Data conversion includes explicit preconditions and reversible mappings.

### Principle VI — API Surface Consistency: PASS

- Routes use `api/{admin,tenant,user}/v1` and names
  `<surface>-api.wallet.*`.
- Command endpoints do not accept replacement balances or trusted context.

### Principle VII — Observability and Testability: PASS

- Public services are endpoint/integration testable.
- Exact financial effects emit durable Wallet audit events and after-commit
  domain events.
- Expiry/reconciliation/liability/export/notification work is queued and
  scheduled explicitly.
- The module test suite is registered in `phpunit.xml`.

### Post-design re-check

PASS. The design introduces no justified constitutional violation. The
cross-module edits are integration adapters in their owning modules and do not
move Wallet business logic outside Wallet.

## Design Decisions

Detailed rationale is in [research.md](research.md). Binding decisions:

1. Use decimal strings and `DECIMAL(10,2)` with bcmath, not integer minor units.
2. Keep posted and held projections on the account; ledger/active holds remain
   authoritative.
3. Lock account then hold in a fixed order for every value/hold mutation.
4. Use positive semantic entry types with positive amounts.
5. Store tenant-scoped idempotency/source-event keys plus a canonical payload
   hash.
6. Make all manual adjustments maker-checker.
7. Keep Wallet as tender after Loyalty/GiftCard, before Payment.
8. Persist per-line/vendor wallet allocations with deterministic remainder
   absorption.
9. Use producer-owned Wallet contracts for Order/Refund integration and
   after-commit events/listeners for lifecycle recovery.
10. Store module-local audit evidence; shared AuditLog remains optional.

## Implementation Phases

### Phase 1 — Corrective schema and foundation

Create reversible migrations in execution order:

1. normalize `wallet_accounts` uniqueness, precision, enum, held projection,
   lifecycle fields, mandated tenant cascade, and retention-safe user/currency
   relationships;
2. normalize `wallet_ledger_entries` precision, semantic enum, balance-before,
   currency, identity, idempotency/source/payload, reversal, actor, and metadata;
3. normalize `wallet_holds` precision, state, identity, stable keys, explicit
   references, capture link, and lifecycle timestamps;
4. create adjustment, order-wallet payment/allocation, reconciliation, audit,
   and export tables.

Add enums, DTOs, exceptions, repository tenant-scoping concern, concrete
repositories, contracts, provider bindings/config merge, translations, factories,
and test suite registration.

Migration safety:

- preflight duplicate `(tenant,user,currency)` and out-of-range balance checks;
- map `active/frozen/closed`, `credit/debit`, and
  `active/captured/released` strings to positive integer values;
- initialize `held_balance` from active holds;
- initialize ledger `balance_before` deterministically per account ordered by
  ID, failing migration if the historical chain cannot be reproduced;
- do not drop legacy columns until replacement values and constraints validate;
- `down()` restores legacy columns/enums/keys where lossless; new workflow tables
  are dropped in reverse dependency order.

### Phase 2 — Account, ledger, and read slice (US1)

- `WalletLedgerService` is the sole posted-balance writer.
- `WalletAccountService` implements lazy account creation and scoped reads.
- Every financial posting locks the account, expires relevant holds when needed,
  validates state/currency/limits, applies bcmath, writes ledger and account
  projection in one transaction, writes audit, and dispatches after commit.
- Model guards prevent ledger update/delete through Eloquent workflows.
- User/Tenant/Admin resources expose only authorized fields.

### Phase 3 — Checkout slice (US2)

- `WalletCheckoutService` implements preview, reserve/replace, attach-order,
  capture, release, and expiry.
- Update Cart customer routes/requests only where the Wallet application
  commands are mounted; Cart never owns Wallet value.
- Update Order checkout to resolve Wallet after Loyalty/GiftCard, persist the
  original payable total and wallet/external allocations, and pass the positive
  external remainder to Payment.
- Update Order confirmation to invoke Wallet capture synchronously before the
  confirmed transition; release on failure/cancellation through idempotent
  lifecycle listeners.
- Wallet-only checkout uses Payment's existing `system_credit` path. Payment
  drivers never see zero amounts.
- Persist `order_wallet_payments` and deterministic item/vendor allocations.

### Phase 4 — Refund slice (US3)

- Extend Refund's persisted destination so `gateway` and `wallet` are explicit
  positive enum values; preserve original payment allocation/headroom.
- Remove the current Wallet `FeatureUnavailableException` branch after Wallet's
  port is bound.
- On `RefundSucceeded`, Wallet restores the wallet-funded share from persisted
  allocations and separately credits gateway/manual value whose destination is
  Wallet.
- Use distinct deterministic source-event keys for restoration versus
  destination credit.
- Closed/closing-account failures create recovery cases; retries are safe.
- Publish settlement reversal allocation facts without exposing wallet account
  data.

### Phase 5 — Adjustment and lifecycle slices (US4/US5)

- Implement immutable adjustment request, approval, rejection, expiry, and
  failed posting.
- Enforce requester/approver separation and distinct permissions.
- Implement freeze, unfreeze, begin-closing, and close state transitions with
  exact guards and audit.
- Queue user/operator notifications after commit.

### Phase 6 — Reporting and operations slice (US6)

- Reconcile ledger sum, active holds, account projections, capture pairs,
  order allocations, and refund headroom.
- Upsert idempotent cases; never update financial authority automatically.
- Add tenant liability, platform aggregate overview, case views, case workflow,
  and queued exports.
- Register expiry every 5 minutes, reconciliation at 02:45, liability snapshot at
  03:15.

### Phase 7 — Integration documentation and issue reconciliation

- Update module/API/business documentation and Postman builders/collections.
- Validate all task paths and requirement traceability.
- Mark issues `#974–#1005` superseded and create/reconcile the replacement issue
  set only when the user authorizes `/speckit.taskstoissues`.

## Project Structure

### Documentation

```text
specs/061-wallet/
├── spec.md
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   └── api-contracts.md
├── checklists/
│   └── requirements.md
└── tasks.md
```

### Wallet source

```text
Modules/Wallet/
├── App/
│   ├── Contracts/
│   │   ├── WalletAccountServiceInterface.php
│   │   ├── WalletLedgerServiceInterface.php
│   │   ├── WalletCheckoutInterface.php
│   │   ├── WalletRefundInterface.php
│   │   ├── WalletAdjustmentServiceInterface.php
│   │   └── WalletReportingServiceInterface.php
│   ├── DTOs/
│   ├── Enums/
│   ├── Events/
│   ├── Exceptions/
│   ├── Filters/
│   ├── Http/
│   │   ├── Controllers/{Admin,Tenant,User}/
│   │   ├── Requests/{Admin,Tenant,User}/
│   │   └── Resources/{Admin,Tenant,User}/
│   ├── Jobs/
│   ├── Listeners/
│   ├── Models/
│   ├── Notifications/
│   ├── Providers/
│   ├── Repositories/Concerns/TenantScopedRepository.php
│   ├── Repositories/
│   ├── Services/
│   └── Support/{Money,SourceEventKeyBuilder}.php
├── Database/{Factories,Seeders,migrations}/
├── config/{config,acl,tenant_acl}.php
├── lang/{en,ar}/app.php
├── routes/{admin-api,tenant-api,user-api}.php
└── tests/{Feature,Integration,Unit}/
```

### Integration edits

```text
Modules/Cart/       # customer Wallet apply/remove/preview entry points if mounted here
Modules/Order/      # checkout DTO/request/service, lifecycle listeners, persisted tender fields
Modules/Payment/    # exact positive external remainder / system_credit compatibility only
Modules/Refund/     # persisted destination and Wallet success adapter
Modules/SettlementPayout/ # allocation event adapter if required
documentation/postman/
phpunit.xml
```

**Structure Decision:** Wallet owns all store-credit state and contracts.
Integration modules receive the minimum adapters needed to consume those
contracts and preserve their own authorities. No direct cross-module Wallet
model query is permitted.

## Data and Contract Artifacts

- [research.md](research.md) — resolved design questions and rejected options
- [data-model.md](data-model.md) — fields, keys, relationships, state machines,
  migration/backfill rules
- [contracts/api-contracts.md](contracts/api-contracts.md) — REST and internal
  service contracts
- [quickstart.md](quickstart.md) — human-run validation scenarios
- [tasks.md](tasks.md) — atomic implementation graph

## Risks and Mitigations

| Risk | Mitigation |
|---|---|
| Schema migration loses financial meaning | New migrations, explicit mapping/backfill preconditions, reversible order, schema tests |
| Concurrent overspend | Fixed lock order, in-transaction validation, projection/authority reconciliation, concurrency tests |
| Duplicate value from retry/event | Tenant-scoped keys, payload hash conflict detection, unique constraints, original-result replay |
| Underpaid mixed order | Persisted tender invariant, capture-before-confirm recovery boundary, explicit recovery case |
| Refund double restoration | Original allocations, restored caches, distinct source-event keys, row locks |
| Cross-tenant leakage | Repository scoping, trusted context, 404 behavior, negative tests across APIs/jobs/exports |
| Financial history deletion | Constitution-mandated tenant cascade plus retention-safe non-tenant FKs, immutable models, and pre-delete offboarding/export tests |
| Scope expansion into regulated wallet | Explicit closed-loop exclusions and no transfer/cash-out/top-up/expiry |

## Complexity Tracking

No Constitution Check violation requires an exception.
