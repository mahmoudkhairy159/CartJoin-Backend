# Wallet Module (Store Credit)

> **2026-11-18 physical obligation retention:** attached ACTIVE holds are not released or expired while the Order-owned handoff port reports retained partial DISPATCHED-or-later evidence, including test evidence. Store/order locks precede wallet account/hold locks. Mutable shipment state/labels alone do not retain money; cart-only expiry remains independent. Retention does not extend TTL or permit overdue capture. See [physical tender retention](../planning/28-physical-tender-retention.md).

> **Status:** Implemented; static review complete, PHPUnit validation pending approval (2026-08-06)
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

`Modules/Wallet` now implements the approved store-credit design:

- tenant/user/currency accounts with posted, held, and derived available value;
- immutable, semantic, exactly-once ledger posting and linked compensation;
- cart preview/reserve/replace/release plus order attach/capture/allocation;
- refund destination credit and proportional original-Wallet restoration;
- maker-checker adjustments and guarded account lifecycle transitions;
- reconciliation cases, liability reporting, audit evidence, and queued exports;
- customer, tenant, and platform routes with their intended guards and ACL keys.

The historical scaffold migrations remain unchanged. Corrective reversible
migrations normalize them and add the workflow tables. Cart owns the
authoritative active-payable context, Order preserves the immutable payable
total and tender split, and Payment charges only `external_payment_due`.

Static PHP syntax and diff checks were completed on 2026-08-06. PHPUnit and
migration execution remain deliberately unrun until the repository owner gives
explicit approval; see `specs/061-wallet/quickstart.md` for the validation gate.

### Convergence review — 2026-08-06 (second pass)

A follow-up review corrected the following defects:

- **Refund replay inflated restoration headroom.** A redelivered `RefundSucceeded`
  returned the original credit but still incremented
  `order_wallet_payment_allocations.restored_amount`, permanently destroying
  headroom for later refunds and breaking the reconciliation invariant.
  Headroom is now consumed only by a genuinely new credit, and the
  payment-level `restored_amount` projection is maintained.
- **An entry could be compensated twice.** `reverse()` only deduplicated by
  idempotency/source key, so a second reversal under a fresh key moved real
  value again. Now guarded in the service and by a unique index on
  `reversal_of_entry_id`.
- **Hold indexes were silently truncated.** The four status-bearing indexes were
  declared on the legacy `status` column immediately before it was dropped, so
  every hold lookup (active-for-cart, expiry sweep, order release) lost its
  status component. Index creation now follows the column swap.
- **Allocation was not largest-remainder.** The last input line absorbed the
  entire truncation residual, which could push a small trailing line far above
  its share and cap the proportional refund restoration of every other line.
  Replaced with true largest-remainder distribution, tie-broken on the lowest
  `order_item_id`.
- **Tender invariant hole.** `attachOrder` accepted a Wallet leg larger than the
  eligible remainder, persisting a negative `external_amount`; Order's
  compensating clamp then guaranteed a misleading tender mismatch. Both sides
  now reject the stale reservation honestly.
- Reconciliation-case resolution writes audit evidence and rejects terminal
  cases; exports honour `wallet.export_row_limit` and chunk instead of loading a
  whole tenant ledger into memory; entry-direction literals derive from
  `WalletLedgerEntryType::creditValues()`; the ledger rollback aborts rather
  than flattening non-legacy entry semantics.

Known remaining gaps (not defects introduced by the above):

- `WalletAdjustmentService::approve()` transitions `PENDING → POSTED` atomically;
  the intermediate `APPROVED` state in the documented machine is unreachable.
- `Modules\Order\App\Events\OrderFailed` is never dispatched, so
  `ReleaseWalletOnOrderFailed` is currently inert. Failure release is covered by
  `OrderService::handleCancellation()` and the `PaymentFailed` listener.
- `downloadExport` returns export metadata rather than streaming a protected
  file; no signed-URL download path exists yet.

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
            active → split            (cart hold divided into per-order child holds
                                       by a multi-vendor checkout; children are
                                       ordinary active holds with order_id set)

Adjustment: pending → approved → posted
            pending → rejected|expired
            approved → failed

Case:       open → investigating → resolved|dismissed
```

A terminal hold never returns to active. Duplicate terminal commands return the
original result or no-op without another financial effect.

`split` is terminal for the **parent** only: its amount now lives on N child holds
that sum exactly to it, so `held_balance` is not touched by the split and the
reconciliation check `sum(active holds) == held_balance` keeps holding. A split
parent does not count against held (`countsAgainstHeld()` is `active`-only) and
records `metadata.split_into` (child ids); each child records
`metadata.parent_hold_id`, the parent's `expires_at`, and its own deterministic
keys (`SourceEventKeyBuilder::holdSplit(tenant, parentHoldId, orderId)`).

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
| `WalletCheckoutInterface` | preview, reserve/replace, attach order (`attachOrder`) or split across N orders (`attachOrders`), capture, release |
| `WalletRefundInterface` | refund destination credit and original-tender restoration |
| `WalletAdjustmentServiceInterface` | request, approve, reject |
| `WalletReportingServiceInterface` | liability, reconciliation, exports |

Order and Refund consume producer-owned Wallet contracts and never import Wallet
models. SettlementPayout consumes immutable allocations/events only.

## Checkout and Refund Flow

```text
server-priced cart (Invoice's CheckoutService)
  → Loyalty adjustment
  → GiftCard reservation
  → Wallet preview/hold
  → N vendor orders created; the ONE cart hold is split into per-order
    child holds via attachOrders(legs) — each leg proportional to that
    order's post-gift-card external_payment_due, legs summing exactly to
    the hold (else wallet-tender-mismatch); N = 1 uses attachOrder()
  → external remainder (per order)
       ├─ > 0: Payment charges exact remainder
       └─ = 0: existing system_credit settlement path
  → paid-order confirmation boundary
  → Wallet captures hold once before Order commits confirmed state
  → order-item/vendor allocations persist
```

Before capture, failure/cancellation releases the hold — for a split checkout,
only that order's child hold, so cancelling one vendor's order never touches a
sibling's tender. After capture, Refund restores only the wallet-funded share recorded against the successful refund's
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
POST   /wallet/accounts/{account}/begin-closing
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

`Modules/Wallet/tests` is registered in `phpunit.xml`. The current test surface
covers schema, basic tenant isolation, accounts, ledger behavior, refund
exactly-once restoration/destination credit, and deterministic order allocation.
Missing concurrency, checkout, lifecycle, reconciliation, reporting, job, and
export suites remain explicit unchecked convergence work.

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
implementation. Implementation and convergence refactoring were authorized on
2026-08-06. Unchecked tasks remain the source of truth for the validation and
integration work that is not yet complete.

## Tenancy Ownership (Feature 077)

All wallet and order-wallet financial records are immutable `T-FIN`; scheduled maintenance is tenant fan-out.
