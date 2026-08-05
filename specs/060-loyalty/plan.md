# Implementation Plan: Loyalty Program — Business-Complete Implementation

**Branch**: `060-loyalty` | **Date**: 2026-08-05 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/060-loyalty/spec.md`

## Summary

Replace the scaffold-only Loyalty module with a tenant-safe rewards ledger built around immutable effective-dated program versions, per-program accounts, expirable point lots, atomic checkout reservations, item/vendor redemption allocations, compensating refund entries, tier history, maker-checker adjustments, notifications, reconciliation, and queued exports. Integrate through producer-owned Loyalty contracts and live Order/Refund/Cart/Pricing/Notification boundaries; do not let controllers or consumer modules manipulate Loyalty models or balances directly.

The existing five tables are retained and expanded through additive module migrations; new operational tables provide the data that the original schema cannot represent. Existing legacy rows receive an explicit migration version and reconciled opening lots/ledger metadata before new financial operations are enabled.

## Technical Context

**Language/Version**: PHP ^8.2 with `declare(strict_types=1);`; Laravel ^12.0

**Primary Dependencies**: `nwidart/laravel-modules` ^12, `prettus/l5-repository`, `tucker-eric/eloquentfilter`, `astrotomic/laravel-translatable`, Laravel database transactions/queues/scheduler/rate limiting, bcmath; no new Composer dependency

**Storage**: Shared MySQL production database; SQLite in-memory tests. Additive/reversible migrations under `Modules/Loyalty/Database/migrations/`; all monetary amounts stored as integer minor units or `DECIMAL(10,2)` at established external boundaries, never floats

**Testing**: PHPUnit feature/unit/integration/concurrency/security tests under `Modules/Loyalty/tests`; explicitly register suite in `phpunit.xml`. Tests are required by the spec and constitution, but are not executed during this planning task

**Target Platform**: Laravel modular-monolith API and queue workers; Admin, Tenant, and User JWT surfaces; no Vendor endpoint in MVP

**Project Type**: API-first modular web service

**Performance Goals**: 95% of ordinary account/history/tier/preview requests complete within 2 seconds under expected load; reservation critical section locks only one account and its selected lots; batch jobs process bounded chunks; exports never block API requests

**Constraints**: Trusted tenant context only; wrong-tenant access is `404`; repository-centralized tenant scoping; append-only financial records; deterministic lock order; source/idempotency uniqueness; one terminal reservation transition; historical rule reproducibility; no direct cross-module model access; no hard deletion of financial history; queued exports/notifications; Octane-safe stateless services. Every persisted enum/closed-set field is an integer-backed `TINYINT` with positive values beginning at `1` and no valid zero state. Every persisted Boolean is a `TINYINT` constrained to `0` or `1`; database-native `ENUM` and Boolean column declarations are prohibited for this feature

**Scale/Scope**: One active default program per tenant; schema supports multiple future programs. Up to millions of ledger/lot rows across tenants, concurrent checkout reservations, daily tenant-timezone expiry/reconciliation, and finance exports

## Constitution Check

*GATE: Passed before research and re-checked after design.*

- **Principle I — Tenant Isolation**: PASS. Every new table has `tenant_id` even where derivable; repositories expose tenant/user-scoped query methods; tenant IDs come from resolved context or trusted events/jobs; unique keys, caches, locks, metrics, jobs, and exports include tenant identity; cross-tenant lookups return `404`.
- **Principle II — Module-First Architecture**: PASS. Loyalty owns its ledger/rules/reservations and exposes `LoyaltyCheckoutInterface`, `LoyaltyEarningInterface`, `LoyaltyRefundInterface`, and reporting/admin service contracts. Cart/Order/Refund consume contracts/events; no consumer queries Loyalty models.
- **Principle III — Convention Over Invention**: PASS. Controllers use services and `ApiResponseTrait`; inputs use Form Requests with the mandatory validation envelope; resources/collections, eloquent filters, enum helpers, and translations follow current project patterns. GiftCard supplies the closest reservation/ledger/reconciliation/export reference.
- **Principle IV — Layered Guards and RBAC**: PASS. Admin/Tenant/User routes include guard and explicit permission/ownership checks. `acl.php` and `tenant_acl.php` are added and merged; `vendor_acl.php` is intentionally absent because Vendor has no surface.
- **Principle V — Migration Discipline**: PASS. All changes are additive and reversible. Tenant FKs cascade where safe; immutable financial children restrict application deletion. Index replacement and legacy backfill are separated and reversible where data preservation permits. All new and converted enum/status columns use `tinyInteger` with integer-backed PHP enums starting at `1`; every Boolean flag uses `tinyInteger` with `0/1` validation and constraints.
- **Principle VI — API Surface Consistency**: PASS. Endpoints use `/api/{admin|tenant|user}/v1/...` and `<surface>-api.loyalty.*` names; the placeholder resource route is removed.
- **Principle VII — Observability and Testability**: PASS. Financial mutations emit domain/audit events, scheduled work is queued/bounded/idempotent, and feature tests cover guards, tenancy, state transitions, concurrency, duplicate events, reconciliation, notification deduplication, and export safety.
- **Tenant Isolation Mandate**: PASS. Manual filters are centralized in a reusable Loyalty repository concern so later `BelongsToTenant` adoption removes one layer without rewriting services.

### Post-design re-check

The design preserves the gates. The additional tables are justified by business invariants that cannot be represented by the four legacy entities: partial FIFO expiry needs lots, checkout concurrency needs reservations/allocations, historical rules need versions, proportional refunds need order/item allocations, tier transitions need history, maker-checker needs requests/approvals, and durable privileged auditing needs module audit records until a stable AuditLog contract exists.

## Architecture and Integration Decisions

### Service decomposition

- `LoyaltyProgramService`: program/version lifecycle and tiers.
- `LoyaltyAccountService`: tenant/user account access and status.
- `LoyaltyLedgerService`: the only writer of posted balances/ledger/lots.
- `LoyaltyEarningService`: delivered-item eligibility, calculation, first-order bonus, tier trigger.
- `LoyaltyRedemptionService`: preview, reserve, update, consume, release, item/vendor allocation.
- `LoyaltyRefundService`: restore redemption and reverse earned points from successful refund/return allocations.
- `LoyaltyTierService`: qualification and append-only tier history.
- `LoyaltyAdjustmentService`: maker-checker manual commands.
- `LoyaltyExpiryService`, `LoyaltyNotificationService`, `LoyaltyReconciliationService`, `LoyaltyLiabilityService`, and `LoyaltyExportService`: operational concerns.

Controllers inject only the relevant service or producer-owned integration interface. Services inject concrete repository classes directly; repository interfaces and repository container bindings are intentionally prohibited. All financial mutation entry points wrap their complete invariant in one database transaction.

### Checkout boundary

`LoyaltyCheckoutInterface` is owned by Loyalty and consumed by Cart/Order. Cart provides authoritative cart totals/items from its Pricing pipeline to side-effect-free preview and reservation methods. Loyalty returns an authorized adjustment plus deterministic item/vendor allocation; Cart/Pricing/Tax remain responsible for final totals and jurisdictional tax treatment. Order consumes the reservation on confirmation or releases it on failure/cancellation. This follows the live GiftCard reservation boundary and avoids adding account-specific mutable state to `PriceContext` or a per-product `PriceStage` that cannot calculate an order-level percentage cap safely.

### Earning and refund boundaries

Queued listeners consume the live `OrderDelivered` event and derive eligible delivered order-item allocations under an explicit tenant. If item-level delivery events are introduced later, the same source-event key format handles them. Successful Refund completion currently lacks a domain event, so Refund must publish a producer-owned `RefundSucceeded` event after its transaction commits; Loyalty listens and uses persisted `RefundItem` allocations. Loyalty publishes tenant-funded discount allocation data for SettlementPayout but does not calculate vendor payable amounts.

### Audit boundary

`Modules/AuditLog` remains scaffold-only and exposes no contract. Loyalty therefore stores durable, append-only `loyalty_audit_events` for privileged Loyalty actions and also emits domain events. A later AuditLog implementation may subscribe/backfill without changing Loyalty business services.

## Project Structure

### Documentation (this feature)

```text
specs/060-loyalty/
├── spec.md
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   └── api-contracts.md
├── checklists/requirements.md
└── tasks.md
```

### Source Code (repository root)

```text
Modules/Loyalty/
├── App/
│   ├── Contracts/                   # program/account/checkout/earning/refund/report/export interfaces
│   ├── DTOs/                        # calculation, preview, reservation, allocation, result commands
│   ├── Enums/                       # lifecycle, transaction, reservation, lot, metric, adjustment/risk enums
│   ├── Events/                      # points/reservation/tier/reconciliation domain events
│   ├── Exceptions/                  # renderable domain/eligibility/state exceptions
│   ├── Filters/                     # existing filters extended for new admin/report queries
│   ├── Http/
│   │   ├── Controllers/{Admin,Tenant,User}/
│   │   ├── Requests/{Tenant,User}/
│   │   └── Resources/{Admin,Tenant,User}/
│   ├── Jobs/                        # expiry, reminders, tiers, reconciliation, exports
│   ├── Listeners/                   # OrderDelivered, cancellation/failure, RefundSucceeded
│   ├── Models/                      # existing models expanded + new operational entities
│   ├── Notifications/               # tenant-branded transactional messages
│   ├── Providers/                   # bindings, config, listeners, schedules, routes
│   ├── Repositories/                # tenant-scoped repositories
│   │   └── Concerns/TenantScopedRepository.php
│   └── Services/                    # decomposed application/domain services
├── Database/
│   ├── Factories/
│   ├── Seeders/
│   └── migrations/                  # additive schema expansion/backfill/index changes
├── config/{config,acl,tenant_acl}.php
├── lang/{en,ar}/app.php
├── routes/{admin-api,tenant-api,user-api,vendor-api}.php
└── tests/{Feature,Unit}/

Modules/Cart/App/
├── Contracts/CartServiceInterface.php
├── Http/Controllers/User/CartController.php
├── Http/Requests/User/Cart/{Preview,Apply}LoyaltyRequest.php
├── Http/Resources/User/Cart/CartResource.php
└── Services/CartService.php          # consumes LoyaltyCheckoutInterface

Modules/Order/App/
├── Events/                           # existing confirmation/delivery/cancellation events
└── Services/OrderService.php         # reservation consume/release integration after commit

Modules/Refund/App/
├── Events/RefundSucceeded.php        # producer-owned integration event
└── Services/RefundService.php        # dispatch after successful commit

Modules/SettlementPayout/App/         # consumes published allocation contract/event only
phpunit.xml                            # register Loyalty suite
```

**Structure Decision**: Keep all loyalty business state and calculations in `Modules/Loyalty`. The only consumer changes are explicit contract/event integrations in Cart, Order, Refund, and SettlementPayout. Do not add a `Pricing\LoyaltyStage`; the current Pricing pipeline resolves individual product variants, while loyalty caps, reservations, and allocations are cart/order-level. Cart continues to own aggregate checkout order and calls Loyalty with authoritative post-price inputs.

## Migration Strategy

1. Add program lifecycle/currency/current-version fields and replace global code uniqueness with `(tenant_id, code)` plus one-active-default enforcement at service/transaction level. Persist lifecycle states as `tinyInteger` values starting at `1` and `is_default`/other flags as `tinyInteger` values restricted to `0/1`.
2. Create immutable `loyalty_program_versions`; generate a version for every existing program before enabling new activity.
3. Expand tiers and create tier translations; populate `tenant_id` from program and create stable codes for legacy rows.
4. Expand accounts; change uniqueness to `(tenant_id, user_id, loyalty_program_id)` only after non-null program backfill; add status/reserved/qualifying/tier/lock fields.
5. Expand transactions with public identity, signed before/after values, version/idempotency/source/reversal/actor/effective/calculation metadata; replace the legacy native database enum with a `tinyInteger`, map legacy string values to integer-backed canonical values beginning at `1`, and protect application update/delete.
6. Create point lots and backfill an opening lot for any positive legacy balance, linked to a migration credit/version. Flag inconsistencies for reconciliation rather than fabricating historical detail.
7. Create reservations, lot allocations, order redemptions, item/vendor allocations, tier histories, adjustment requests, exports, risk alerts, and audit events.
8. Add indexes/check constraints supported by both MySQL and SQLite-safe test migrations; validate every Boolean as exactly `0` or `1` and every enum as one of its positive `tinyInteger` values; enforce remaining state invariants in transactional services where cross-database checks differ.

## Delivery Phases

1. **Foundation and migration safety**: schema, enums, concrete repositories, legacy backfill, tenant-scoped constraints, service/integration interfaces, provider bindings, factories.
2. **Program governance**: program/version lifecycle, tiers/translations, Admin/Tenant APIs, ACL, audit.
3. **Ledger/accounts/earning**: immutable ledger/lots, account views, delivery listener, first-order bonus, notification, tier evaluation.
4. **Checkout redemption**: preview/apply/remove, atomic lot reservation, Order consume/release, allocation publication, concurrency hardening.
5. **Refund/clawback and adjustments**: RefundSucceeded integration, proportional compensations, bounded negatives/risk signals, maker-checker flows.
6. **Expiry/operations/reporting**: scheduled expiry/reminders/tier reconciliation, liability/aging reports, queued exports, platform overview/risk/reconciliation.
7. **Hardening**: guard/tenant/security/concurrency/idempotency tests, observability, documentation, quickstart validation.

## Complexity Tracking

| Additional design element | Why needed | Simpler alternative rejected because |
|---|---|---|
| Point lots and lot allocations | Partial FIFO redemption/expiry and reservation protection | A transaction `expires_at` cannot identify which partially spent points remain |
| Program versions | Reproduce historical financial decisions after configuration changes | Reading current program fields silently changes historical meaning |
| Reservation + allocation tables | Prevent concurrent cart double spend and represent one terminal outcome | Immediate debit mishandles abandoned/failed carts; a single account counter cannot restore exact lots |
| Order/item/vendor redemption allocations | Deterministic partial refunds and settlement funding | JSON-only totals cannot enforce or query exact reversible allocations reliably |
| Loyalty audit events | Durable privileged audit while shared AuditLog lacks a contract | Logs alone are not durable/queryable business evidence |
