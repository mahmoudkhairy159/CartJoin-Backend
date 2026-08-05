# Implementation Plan: Secure Tenant Gift Cards

**Feature:** `059-gift-card`<br>
**Date replanned:** 2026-08-05<br>
**Spec:** [spec.md](spec.md)<br>
**Type:** IMPLEMENT — explicitly requested implementation only

## Summary

Replace the current unsafe GiftCard scaffold with a tenant-isolated stored-value module supporting secure digital purchased/compensatory cards, append-only ledger accounting, durable checkout reservations, idempotent consumption/restoration, policy snapshots, and liability reconciliation. Integrate through producer-owned contracts; keep generic store/refund credit in Wallet and treat gift-card value as tender after order calculation.

## Technical Context

**Runtime:** PHP 8.1+ / Laravel 12 modular monolith<br>
**Architecture:** `Controller → ServiceInterface → Service → Repository → Model`; Prettus repositories and EloquentFilter<br>
**Storage:** Shared MySQL/MariaDB; additive/reversible module migrations; `DECIMAL(10,2)` money and bcmath strings<br>
**Auth:** `admin-api`, `tenant-api`, `user-api`; custom `acl.php`/`tenant_acl.php`; no vendor surface<br>
**Responses:** `ApiResponseTrait`, Form Requests with mandatory `failedValidation()`, Resources/Collections<br>
**Concurrency:** database transactions, `lockForUpdate()`, tenant-scoped unique idempotency/source keys<br>
**Async:** delivery, expiry, exports, and reconciliation on named queues; dispatch after commit<br>
**Testing:** PHPUnit plan under `Modules/GiftCard/tests`; add suite to `phpunit.xml` (do not run without user approval)

## Current-State Gap Map

| Current scaffold | Gap | Planned change |
|---|---|---|
| Plaintext `(tenant_id, code)` | Secret exposure/enumeration | Digest + masked fields + POST validation + throttling |
| Four simple statuses | No paid/activation/suspension lifecycle | Backed enums and explicit state service |
| `DECIMAL(12,2)` limited rows | Project money convention and weak ledger | Additive conversion/evolution to `DECIMAL(10,2)`, signed movements, before/after, currency, keys |
| No reservations | Quote races/double spend | `gift_card_reservations` with TTL and atomic transitions |
| Redemption lacks tenant/currency/ledger link | Weak isolation/reconciliation | Add required FKs/fields and restoration tracking |
| No policies | Legal/commercial rules not snapshotable | `gift_card_policies` plus `policy_snapshot` |
| Store-credit enum | Duplicates Wallet | Migration/quarantine strategy; no new store-credit behavior |
| Stub controller/resource route | Violates API conventions | Explicit surface controllers/routes/requests/resources |
| No services/repositories/ACL/tests | Violates constitution | Full stack, bindings/config, and PHPUnit coverage |

## Constitution Check (Pre-Design)

- **I Tenant Isolation — PASS:** Tenant-scoped repositories; request tenant IDs rejected; wrong-tenant 404; direct tenant columns on every financial entity; jobs carry tenant explicitly.
- **II Module-First — PASS:** GiftCard owns contracts and business logic; consumers call interfaces/events. No root `app/` business logic.
- **III Convention — PASS:** standard requests/resources/filters/enums/response envelope, bcmath money.
- **IV Guards/RBAC — PASS:** admin and tenant endpoints use guard plus one ACL key; user endpoints use user guard/ownership; vendor surface empty.
- **V Migrations — PASS WITH REQUIRED WORK:** additive, reversible schema evolution; explicit legacy transition; retained financial history requires offboarding treatment rather than blind cascade deletion.
- **VI API — PASS:** explicit versioned routes/names; raw codes sent only in POST bodies.
- **VII Observability/Testability — PASS:** queued long work, masked audit/security telemetry, PHPUnit tasks, concurrency/idempotency verification.

No Principle I, II, or IV violation is accepted.

## Phase 0 — Research Decisions

Decisions and rejected alternatives are recorded in [research.md](research.md): Wallet boundary, secure lookup, tender ordering, reservation model, money representation, lifecycle/idempotency, retention, and integration ownership.

## Phase 1 — Data and Contracts

### Schema evolution

1. Add public/masked/digest identity, owner/lifecycle/policy/idempotency fields to `gift_cards`.
2. Evolve transactions into an immutable signed ledger with currency, before/after, idempotency/source/actor/reversal/effective fields.
3. Create `gift_card_reservations` and `gift_card_policies`.
4. Enrich `order_gift_card_redemptions` with tenant, currency, transaction, restored amount, and allocation metadata.
5. Provide a safe transition for existing plaintext/legacy-type rows; do not expose them until migrated/quarantined.

### Application structure

```text
Modules/GiftCard/App/
├── Contracts/              # service/repository/integration contracts
├── DTOs/                   # bcmath-string command/result data
├── Enums/                  # card, reservation, ledger, policy types
├── Models/                 # card, transaction, reservation, redemption, policy
├── Repositories/           # centralized tenant-scoped persistence
├── Services/               # code, ledger, issue, reservation, restoration, reports
├── Http/
│   ├── Controllers/{Admin,Tenant,User}/
│   ├── Requests/{Tenant,User}/...
│   └── Resources/{Admin,Tenant,User}/...
├── Jobs/Events/Listeners/Notifications/
└── Providers/
Modules/GiftCard/config/{acl.php,tenant_acl.php,config.php}
Modules/GiftCard/routes/{admin-api.php,tenant-api.php,user-api.php,vendor-api.php}
Modules/GiftCard/Database/{migrations,Factories,Seeders}/
Modules/GiftCard/tests/{Unit,Feature}/
```

### Integration ownership

- GiftCard owns activation/reservation/consume/release/restore/read contracts.
- Product/Cart/Order/Payment/Refund call or publish into those contracts; exact consumer edits are separate, explicit tasks.
- Payment owns `system_credit` settlement; Wallet owns refund/store credit; SettlementPayout consumes order allocation, never code/ledger secrets.

API and application contracts are in [contracts/api-contracts.md](contracts/api-contracts.md); entity/state details are in [data-model.md](data-model.md).

## Phase 2 — Ordered Delivery

1. Schema/security foundation and legacy transition.
2. Models/enums/repositories and centralized isolation.
3. Ledger/code/policy/issuance services.
4. Customer claim/validation and tenant/platform administration.
5. Cart application plus Order reservation lifecycle.
6. Payment activation/zero-remainder and Refund restoration integration.
7. Notifications, expiry, reporting, reconciliation, exports.
8. Tests, docs, Postman, and operational runbooks.

Atomic file-level work is defined in [tasks.md](tasks.md). `/speckit.implement` and `/speckit.converge` require an explicit user request for this named module.

## Risk Controls

- **Secret migration:** Existing plaintext codes are never copied into logs/tasks; migration tooling operates in place and redacts output.
- **Financial deletion:** Do not cascade away ledger history without documented tenant offboarding/retention behavior.
- **Cross-module sequencing:** Land producer contracts before consumer wiring; guard absent consumers with explicit unavailable behavior, never silent partial accounting.
- **Race safety:** All reserve/consume/release/restore paths lock authoritative rows and use unique source keys.
- **Legal defaults:** no expiry/fees until policy approval.

## Constitution Check (Post-Design)

PASS. Design centralizes tenant scoping, preserves module boundaries, supplies mandatory layers/RBAC, adds reversible schema changes, and plans observable/testable financial operations. The former no-migration/read-only-preview design has been removed because it could not satisfy Principles I, V, or VII.
