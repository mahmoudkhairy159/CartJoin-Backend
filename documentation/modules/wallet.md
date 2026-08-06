# Wallet Module (Store Credit)

> **Status:** Scaffolded; implementation re-planned 2026-08-06
> **Feature spec:** [`specs/061-wallet`](../../specs/061-wallet/)
> **Business requirements:** [`wallet-business-requirements-and-implementation-plan.md`](../Feature%20Business%20Requirements/wallet-business-requirements-and-implementation-plan.md)
> **Namespace:** `Modules\Wallet`
> **Phase:** 10 — Gift Cards, Loyalty, and Store Wallet

## Purpose

Wallet is the canonical tenant-funded, user-bound store-credit ledger. It
supports refund credit, goodwill/manual adjustments, checkout reservations,
wallet-only and mixed-tender payment, restoration of wallet-funded refunds,
account controls, liability reporting, and reconciliation.

Wallet value is closed-loop and non-transferable. It is not cash, a bank
account, a gift card, loyalty points, a gateway, or a vendor settlement account.

## Current Implementation State

`Modules/Wallet` is a scaffold:

- models: `WalletAccount`, `WalletLedgerEntry`, `WalletHold`;
- filters for those models;
- three initial migrations;
- one generated `User/WalletController` and a generated resource route;
- empty admin, tenant, and vendor route files;
- no contracts, repositories, services, DTOs, enums, requests, resources, ACL,
  events/listeners, jobs, translations, or tests.

The scaffold must not be treated as an approved design. Confirmed gaps include:

| Gap | Impact |
|---|---|
| Account unique key is `(tenant_id, user_id)` | Prevents one account per currency |
| Money columns are `DECIMAL(12,2)` | Conflicts with project `DECIMAL(10,2)` convention |
| Native database enums | Conflicts with positive tiny-integer enum convention |
| Ledger lacks balance-before, semantic type, idempotency, source-event, reversal, currency, and actor fields | Cannot guarantee reproducible exactly-once value |
| Holds lack `expired`, lifecycle timestamps, capture link, stable keys, and currency | Cannot safely retry or reconcile checkout |
| Account has no held-balance projection or `closing` state | Cannot express available balance or safe closure |
| User/account financial foreign keys cascade delete | Must be retention-safe; tenant cascade remains mandatory |
| No adjustment, order allocation, reconciliation, audit, or export entities | Required workflows cannot be implemented |
| Route provider mounts prefixes without guard/permission configuration at module level | Generated routes are not an approved API surface |
| No service/repository layering or tenant-scoped repository | Violates Principles I and II |

All corrections are delivered in new reversible migrations; the three original
scaffold migrations remain unchanged for migration history.

## Actors and Surfaces

| Actor | Guard | Surface | Capabilities |
|---|---|---|---|
| Customer | `user-api` | `/api/user/v1/wallet/...` | Own balances, ledger, preview/apply/remove wallet tender |
| Tenant Admin | `tenant-api` | `/api/tenant/v1/wallet/...` | Accounts, maker-checker adjustments, lifecycle, liability, reconciliation, exports |
| Platform Admin | `admin-api` | `/api/admin/v1/wallet/...` | Aggregate oversight and compliance freeze/unfreeze |
| Vendor Admin | — | None | Explicitly excluded |

Every record-level query is tenant-scoped. `tenant_id` comes from resolved
context, never request data. Wrong-tenant access returns `404`.

## Resolved Domain Rules

- One account per `(tenant_id, user_id, currency_id)`.
- Money uses two-decimal strings, `DECIMAL(10,2)`, and bcmath; never floats.
- `balance` is posted balance; `held_balance` is the active-hold projection;
  `available_balance = balance - held_balance`.
- Ledger entries and active holds are authoritative; cached account values are
  transactionally maintained projections.
- Every posted amount is positive; semantic type determines credit/debit.
- Ledger entries are append-only. Corrections use linked compensating entries.
- Every financial command has tenant-scoped idempotency and source-event keys.
- Wallet is applied after Loyalty and GiftCard and before external Payment.
- Holds default to 30 minutes and capture in full only.
- Manual adjustments always require a different approver.
- Frozen wallets accept system refund/restoration and approved manual credits,
  but reject new holds/debits.
- Closure requires zero posted balance, zero held balance, and no pending
  adjustment or blocking reconciliation case.
- No transfers, cash-out, top-up, overdraft, expiry, cross-currency conversion,
  GiftCard conversion, or Loyalty conversion in MVP.

## State Machines

```text
Account:    active → frozen → active
            active|frozen → closing → closed

Hold:       active → captured|released|expired

Adjustment: pending → approved → posted
            pending → rejected|expired
            approved → failed

Case:       open → investigating → resolved|dismissed
```

A terminal hold never returns to active. Duplicate terminal commands return the
original result or no-op without another financial effect.

## Data Model

### Existing tables to correct additively

| Entity | Table | Required corrected shape |
|---|---|---|
| `WalletAccount` | `wallet_accounts` | public ID; tenant/user/currency unique; posted and held balances; integer status; lifecycle evidence; lock version; retention-safe relationships |
| `WalletLedgerEntry` | `wallet_ledger_entries` | public ID; currency; semantic type; positive amount; balance before/after; idempotency/source/payload hash; reversal and actor links; immutable timestamps |
| `WalletHold` | `wallet_holds` | public ID; currency; integer state including expired; stable keys; cart/order/payment references; capture link; lifecycle timestamps |

### New tables

| Entity | Table | Purpose |
|---|---|---|
| `WalletAdjustmentRequest` | `wallet_adjustment_requests` | Immutable maker-checker request/decision/posting evidence |
| `OrderWalletPayment` | `order_wallet_payments` | Wallet tender captured for one order/attempt |
| `OrderWalletPaymentAllocation` | `order_wallet_payment_allocations` | Per-order-item/vendor funding and restored totals |
| `WalletReconciliationCase` | `wallet_reconciliation_cases` | Mismatch/recovery workflow; never automatic ledger rewrite |
| `WalletAuditEvent` | `wallet_audit_events` | Durable module-local financial/access audit |
| `WalletExport` | `wallet_exports` | Queued export lifecycle and tenant-scoped file reference |

Persisted enums are positive integer-backed and stored as `tinyInteger`. Boolean
fields are `tinyInteger` restricted to `0/1`.

## Service Architecture

```text
Controller
  → ServiceInterface
    → Service (transaction orchestration)
      → concrete Repository (tenant scoping)
        → Model
```

Financial writes route through `WalletLedgerService`, the sole posted-balance
writer. Account and hold rows are locked before validating or mutating balance.

Primary contracts:

| Contract | Responsibility |
|---|---|
| `WalletAccountServiceInterface` | own/admin reads and account lifecycle |
| `WalletLedgerServiceInterface` | idempotent credit/debit/reversal posting |
| `WalletCheckoutInterface` | preview, reserve/replace, attach order, capture, release |
| `WalletRefundInterface` | refund destination credit and original-tender restoration |
| `WalletAdjustmentServiceInterface` | request, approve, reject |
| `WalletReportingServiceInterface` | liability, reconciliation, exports |

Order and Refund consume producer-owned Wallet contracts and never import Wallet
models. SettlementPayout consumes immutable allocations/events only.

## Checkout and Refund Flow

```text
server-priced order
  → Loyalty adjustment
  → GiftCard reservation
  → Wallet preview/hold
  → external remainder
       ├─ > 0: Payment charges exact remainder
       └─ = 0: existing system_credit settlement path
  → paid-order confirmation boundary
  → Wallet captures hold once before Order commits confirmed state
  → order-item/vendor allocations persist
```

Before capture, failure/cancellation releases the hold. After capture, Refund
restores only the wallet-funded share recorded against the successful refund's
order-item allocations. Gateway-paid value may separately be credited to Wallet
when the approved refund destination is `wallet`. Both effects are idempotent and
traceable to the Refund.

## API Summary

Customer:

```http
GET    /wallet/accounts
GET    /wallet/accounts/{publicId}
GET    /wallet/accounts/{publicId}/ledger
POST   /cart/wallet/preview
PUT    /cart/wallet
DELETE /cart/wallet
```

Tenant:

```http
GET    /wallet/accounts
GET    /wallet/accounts/{account}
GET    /wallet/accounts/{account}/ledger
POST   /wallet/accounts/{account}/adjustments
GET    /wallet/adjustments
POST   /wallet/adjustments/{adjustment}/approve
POST   /wallet/adjustments/{adjustment}/reject
POST   /wallet/accounts/{account}/freeze
POST   /wallet/accounts/{account}/unfreeze
POST   /wallet/accounts/{account}/close
GET    /wallet/liability
GET    /wallet/reconciliation-cases
POST   /wallet/exports
```

Platform:

```http
GET    /wallet/overview
GET    /wallet/reconciliation-cases
POST   /wallet/accounts/{account}/freeze
POST   /wallet/accounts/{account}/unfreeze
```

Full paths use the project `api/{surface}/v1` prefixes. Controllers use
`ApiResponseTrait`; requests implement the custom 422 envelope; list responses
use API Resources/Collections and EloquentFilter.

## ACL

Tenant keys:

```text
wallet.accounts.show
wallet.ledger.show
wallet.adjustments.request
wallet.adjustments.approve
wallet.adjustments.reject
wallet.accounts.freeze
wallet.accounts.unfreeze
wallet.accounts.close
wallet.liability.show
wallet.reconciliation.show
wallet.exports.create
```

Platform keys:

```text
wallet.overview.show
wallet.reconciliation.show
wallet.accounts.compliance-freeze
wallet.accounts.compliance-unfreeze
```

No vendor ACL or vendor routes are added.

## Jobs and Events

| Job | Queue | Schedule |
|---|---|---|
| `ExpireWalletHoldsJob` | `maintenance` | Every 5 minutes |
| `ReconcileWalletAccountsJob` | `maintenance` | Daily 02:45 |
| `GenerateWalletLiabilitySnapshotJob` | `maintenance` | Daily 03:15 |
| `GenerateWalletExportJob` | `exports` | On demand |
| transaction notifications | `default` | After commit |

Published events cover credits/debits, hold lifecycle, account lifecycle,
adjustment posting, order allocation, and reconciliation mismatch. Wallet
consumes Order/Payment/Refund lifecycle signals idempotently.

## Reconciliation

The reconciler compares ledger sum, active-hold sum, cached account projections,
captured hold/debit pairs, order allocation totals, and refund restoration
headroom. A mismatch opens or updates an idempotent reconciliation case. It does
not silently correct ledger or account history.

## Test Scope

Implementation requires PHPUnit tests for schema, tenant isolation, permissions,
ledger immutability/idempotency, balance math, concurrent holds/debits, terminal
hold races, wallet-only/mixed checkout, refund credit/restoration, maker-checker,
account states, reconciliation, and export security. Add
`Modules/Wallet/tests` to `phpunit.xml`.

Per repository policy, agents write tests when implementing but do not execute
test commands without explicit human confirmation.

## Dependencies

- **Required:** Tenant, User, Currency, Cart, Order, Payment, Refund, Notification.
- **Integration consumers:** Order, Refund, SettlementPayout.
- **Sibling tenders:** GiftCard and Loyalty; no Wallet conversion dependency.
- **No hard AuditLog dependency:** Wallet stores durable local audit events and
  may forward them to AuditLog later.

## Planning Status

`specs/061-wallet` supersedes the former 32-task plan and GitHub issues
`#974–#1005`. The replacement issue set must be reconciled or re-issued before
implementation. The live scaffold remains unchanged until the user explicitly
authorizes `/speckit.implement` for Wallet.
