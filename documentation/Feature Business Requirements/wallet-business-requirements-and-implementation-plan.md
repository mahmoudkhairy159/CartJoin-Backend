# Wallet (Store Credit) — Business Requirements and Implementation Plan

> **Status:** Implementation converged; automated validation pending owner approval
> **Last updated:** 2026-08-06
> **Module:** `Modules/Wallet`
> **Spec:** `specs/061-wallet/`
> **Phase:** 10 — Gift Cards, Loyalty, and Store Wallet

## 1. Executive Summary

Wallet is the tenant-owned, user-bound store-credit ledger. It lets a tenant
credit a customer for refunds, goodwill, or approved manual corrections and
lets the customer spend that value at checkout. Wallet value is closed-loop,
non-transferable, non-withdrawable, and denominated in one currency.

The Wallet scaffold has been expanded into the planned modular implementation:
corrective migrations, tenant-scoped repositories, service contracts, exact-once
ledger and hold workflows, Order/Payment/Refund integration, maker-checker
adjustments, lifecycle controls, reconciliation, reporting, audit, and exports.
The historical scaffold migrations remain intact and are normalized additively.

The 2026-08-06 convergence review corrected balance-changing reversals, held
balance enforcement, checkout replay and lock ordering, authoritative Cart
context, immutable Order tender totals, external Payment amount selection,
proportional refund restoration, lifecycle guards, and scheduled/export paths.
PHPUnit and migration execution have not been run because repository policy
requires separate explicit owner approval.

## 2. Product Boundary

Wallet owns:

- one store-credit account per tenant, user, and currency;
- immutable store-credit credits, debits, reversals, and restorations;
- available-balance calculation;
- checkout preview, reservation, capture, release, and expiry;
- wallet-only and wallet-plus-gateway payment allocation;
- refund-to-wallet credit and restoration of wallet-funded tender;
- maker-checker manual adjustments;
- freeze, unfreeze, closing, and closure workflows;
- tenant liability reporting, reconciliation cases, exports, and wallet audit
  evidence;
- producer-owned contracts used by Order and Refund.

Wallet does not own:

- product prices, discounts, tax, shipping, or order totals;
- external payment authorization, capture, or reversal;
- refund approval or refundable-amount calculation;
- gift-card issuance, codes, claims, or balances;
- loyalty earning, points, tiers, expiry, or redemption;
- vendor commission or payout calculation;
- user-to-user transfers, cash withdrawal, top-up, overdraft, foreign exchange,
  fees, dormancy charges, or wallet-value expiry.

### 2.1 Boundaries with sibling finance modules

- GiftCard remains a separate tender and ledger. GiftCard-to-Wallet conversion
  is deferred; value must never be spendable in both ledgers.
- Loyalty remains a points ledger and applies its own authorized checkout
  adjustment. Loyalty-to-Wallet conversion is deferred.
- Wallet is applied after Loyalty and GiftCard and before an external gateway.
- Payment records only the external or synthetic payment leg. Wallet owns the
  wallet tender record and allocations.
- Refund decides whether a refund succeeds and how much is refundable. Wallet
  consumes a successful refund through an idempotent contract/event and never
  invents a refund amount.
- SettlementPayout consumes order/refund allocation facts. It never reads or
  mutates a customer wallet.

## 3. Actors and Authorization

| Actor | Guard | Capabilities | Scope |
|---|---|---|---|
| Customer | `user-api` | View own accounts and ledger; preview/apply/remove wallet tender | Authenticated user in resolved tenant |
| Tenant Admin | `tenant-api` | View accounts; request/approve/reject adjustments; freeze/unfreeze/close; view liability and reconciliation; request exports | Resolved tenant only |
| Platform Admin | `admin-api` | Aggregate oversight; view reconciliation cases; compliance freeze/unfreeze | Cross-tenant only with explicit permission |
| System | Internal | Post refund/restoration credits; reserve/capture/release; expire holds; reconcile | Explicit tenant, user, currency, and source context |
| Vendor Admin | `vendor-api` | No Wallet access | None |

Authorization rules:

1. `tenant_id` always comes from resolved trusted context, never request data.
2. Wrong-tenant and inaccessible resource identifiers return `404`, not `403`.
3. Customer reads require tenant, authenticated user, and currency ownership.
4. Tenant commands require both tenant scoping and the exact Wallet permission.
5. The adjustment requester can never approve or reject their own request.
6. Platform aggregate and record-level permissions remain separate.
7. Jobs and events carry explicit tenant and source identifiers and do not infer
   scope from a web request.
8. Tenant scope is included in database predicates, idempotency keys, locks,
   queues, cache keys, export paths, logs, and metrics.

## 4. Resolved MVP Decisions

| Decision | MVP rule |
|---|---|
| Money representation | Canonical two-decimal strings; `DECIMAL(10,2)` persistence; bcmath; never floats |
| Account uniqueness | One account per `(tenant_id, user_id, currency_id)` |
| Account creation | Lazy on first valid credit or checkout preview; creation adds no value |
| Hold TTL | 30 minutes by default; tenant configuration may shorten or extend it within platform limits |
| Capture | Full capture only; change requested value by idempotently replacing the active hold before capture |
| Tender order | Price/discount/tax/shipping → Loyalty adjustment → GiftCard → Wallet → external gateway |
| Split payment | Included; Wallet is applied first and gateway receives only the remainder |
| Zero external remainder | Payment creates/uses the existing `system_credit` settlement path; no external driver receives a zero-value request |
| Refund restoration | Based on persisted original per-line tender allocations, with deterministic largest-remainder rounding |
| Manual adjustments | Every request requires a different approver; no single-actor fast path |
| Frozen credits | System refund/restoration and approved manual credits are allowed; new holds/debits are blocked |
| Closure | Requires zero posted balance, zero held balance, and no pending adjustment/reconciliation blocker |
| Wallet expiry | Not supported |
| Negative balance | Not supported; recovery becomes a frozen-wallet reconciliation case |
| Transfers/cash-out/top-up | Not supported |
| GiftCard/Loyalty conversion | Deferred from Wallet MVP |

## 5. Business Concepts and Invariants

### 5.1 Balances

```text
posted_balance    = sum(posted ledger credits) - sum(posted ledger debits)
held_balance      = sum(active hold amounts)
available_balance = posted_balance - held_balance
```

`wallet_accounts.balance` and `wallet_accounts.held_balance` are cached
projections. The append-only ledger and active holds are authoritative. All
amounts are positive two-decimal values; semantic entry type determines credit
or debit direction.

Hard invariants:

- posted balance is never negative;
- held balance is never negative and never exceeds posted balance;
- every posted mutation has one immutable ledger entry;
- every capture has exactly one checkout debit entry;
- every source event and idempotency key produces at most one financial effect;
- a terminal hold never returns to active;
- tenant, user, and currency must agree across account, hold, ledger, order, and
  refund context;
- every Wallet-owned `tenant_id` foreign key cascades on an explicitly authorized
  tenant hard delete as required by the constitution; user, account, order,
  refund, and source deletion must not independently erase financial history.

### 5.2 Account states

```text
active → frozen → active
active → closing → closed
frozen → closing → closed
```

| Operation | Active | Frozen | Closing | Closed |
|---|---:|---:|---:|---:|
| System refund/restoration credit | Yes | Yes | Review | No |
| Approved manual credit | Yes | Yes | No | No |
| New hold/debit | Yes | No | No | No |
| Capture existing hold | Yes | Yes | Yes | No unresolved hold may exist |
| Release/expire existing hold | Yes | Yes | Yes | Idempotent historical call only |
| View history | Yes | Yes | Yes | Yes |

### 5.3 Hold states

```text
active → captured
active → released
active → expired
```

Capture, release, and expiry are idempotent. A capture-versus-release race has
one winner under row locking and state predicates.

### 5.4 Adjustment states

```text
pending → approved → posted
pending → rejected
pending → expired
approved → failed
```

Approval revalidates account state, amount, limits, available balance, actor
separation, and the immutable command payload before posting.

## 6. Functional Requirements

### BR-WAL-001 — Tenant, user, and currency isolation

1. Each account belongs to one tenant, one user, and one currency.
2. A user may have independent accounts in multiple tenants and currencies.
3. Wallet value cannot cross tenants or currencies.
4. Account creation is idempotent on `(tenant, user, currency)`.
5. Every child record repeats `tenant_id` and `currency_id` where needed for
   direct safe filtering and reconciliation.

Acceptance:

- a wrong-tenant identifier always returns `404`;
- a mismatched currency command makes no mutation;
- two concurrent first credits create one account.

### BR-WAL-002 — Immutable, idempotent ledger

1. Every balance mutation writes an append-only ledger entry containing entry
   type, amount, balance before/after, currency, source, source-event key,
   idempotency key, actor, reason, metadata, and effective time.
2. Posted entries cannot be updated or deleted by application workflows.
3. Corrections and reversals use compensating entries linked to the original.
4. Reusing an idempotency key with the same canonical payload returns the
   original result; reuse with a different payload fails and is audited.
5. Source-event uniqueness prevents duplicate delivery from posting twice.
6. Account and ledger updates happen in one transaction while the account row is
   locked.

Entry types include refund credit, refund restoration, goodwill credit, manual
credit/debit, checkout debit, reversal credit/debit, correction credit/debit,
migration credit/debit, and recovery offset.

### BR-WAL-003 — Customer balance and history

1. Customers can view every own currency account, posted balance, held balance,
   available balance, state, recent ledger entries, and last activity time.
2. Ledger history is paginated, filterable by type/date, and contains masked
   source descriptions without internal risk notes.
3. Checkout balance reads are strongly consistent; non-transactional reporting
   projections expose their as-of timestamp.
4. A missing account may be represented as zero balance without creating value.

### BR-WAL-004 — Checkout preview and reservation

1. Preview is side-effect-free and returns the maximum applicable wallet amount
   after Loyalty and GiftCard effects.
2. The customer may request a positive amount or “use maximum.”
3. Applying Wallet creates or idempotently replaces one active hold for the
   checkout/order attempt.
4. Hold creation locks the account, expires stale holds, validates tenant/user/
   currency/order version and configured limits, then updates held balance.
5. Total active holds never exceed posted balance.
6. Hold creation does not change posted balance.
7. Removing Wallet releases the active hold without a ledger credit.

Critical acceptance: with `100.00` posted and no holds, two concurrent `80.00`
requests cannot both succeed; held balance never exceeds `100.00`.

### BR-WAL-005 — Capture, release, and expiry

1. Confirmation captures a valid active hold in one transaction: lock account
   and hold, post one checkout debit, update posted/held projections, link the
   ledger entry, and mark captured.
2. Capture is full and exactly once. Duplicate capture returns the original
   result.
3. Failure or cancellation before capture releases the hold immediately.
4. The expiry job marks overdue active holds expired; TTL is a safety net, not
   the primary failure path.
5. Capture of an expired/released hold is rejected with no ledger effect.
6. Pre-existing valid holds may capture while the account is frozen or closing.

### BR-WAL-006 — Mixed and wallet-only checkout

1. Wallet is tender, not a discount, and never changes product, discount, tax,
   shipping, or fee values.
2. The order persists original total, wallet amount, external amount, and tender
   allocation invariants.
3. Wallet may cover any positive amount up to the eligible remainder.
4. If external remainder is positive, Payment charges exactly that remainder.
5. If external remainder is zero, no external gateway driver is called and the
   existing `system_credit` path completes normal paid-order orchestration.
6. Wallet capture occurs only when the order can be confirmed as paid.
7. If gateway succeeds but wallet capture fails, the order enters recovery and
   is not confirmed as fully paid.

### BR-WAL-007 — Order and vendor allocation

1. Every captured wallet payment is stored once per order and linked to hold and
   debit entry.
2. Wallet value is allocated across order items and vendors using the same
   deterministic proportions used by checkout/refund accounting.
3. Allocation amounts sum exactly to the captured wallet amount; the final
   eligible line absorbs the bcmath rounding remainder.
4. Settlement receives order funding/reversal references, not wallet account
   access.
5. Vendor surfaces never expose customer Wallet data.

### BR-WAL-008 — Refund-to-wallet and restoration

Wallet supports two distinct effects:

- **refund destination credit:** gateway/manual-paid value is intentionally
  returned as store credit after Refund succeeds;
- **wallet tender restoration:** the wallet-funded share of a successful refund
  is restored from the original order-wallet allocations.

Rules:

1. Refund remains authoritative for approval, amount, items, and terminal state.
2. Wallet posts only after a successful Refund event/contract call.
3. Each refund effect uses a deterministic source-event key and posts once.
4. Restoration cannot exceed the un-restored wallet allocation for the refunded
   lines.
5. Partial refunds use persisted per-line allocations and deterministic
   remainder absorption.
6. Frozen accounts accept these system credits.
7. Closed/closing accounts create a reconciliation case instead of silently
   losing or redirecting value.
8. Reversing an erroneous credit posts a linked debit if funds are available;
   otherwise Wallet freezes the account and opens a recovery case.

### BR-WAL-009 — Manual adjustments

1. A requester with `wallet.adjustments.request` submits account, direction,
   amount, reason code, note, idempotency key, and optional evidence reference.
2. A different actor with `wallet.adjustments.approve` approves or rejects.
3. The command payload becomes immutable after request creation.
4. Approval occurs under transaction, revalidates limits and available balance,
   and posts exactly once.
5. Manual debit cannot consume active held value or create a negative balance.
6. Rejection, expiry, or failed approval has no ledger effect.
7. Request, decision, posting, and failures retain durable audit evidence.

### BR-WAL-010 — Freeze, unfreeze, closing, and closure

1. Status commands require dedicated permission, reason, actor, timestamp, and
   audit event.
2. Freeze blocks new holds and debits immediately but preserves history/value.
3. Unfreeze requires a resolution note.
4. Closing blocks new activity while existing holds and pending operations
   resolve.
5. Close succeeds only at zero posted balance, zero held balance, and with no
   pending adjustment or blocking reconciliation case.
6. Closed account history remains readable and retained.

### BR-WAL-011 — Limits and abuse controls

1. Tenant/currency policy may configure maximum transaction, daily credit,
   daily debit, and account balance values; absent settings mean no extra tenant
   cap beyond schema and business invariants.
2. Administrative and checkout command endpoints are rate limited.
3. Rapid refund-to-wallet spend, repeated hold abandonment, duplicate payload
   conflicts, adjustment concentration, and failed captures emit risk/audit
   signals.
4. A risk signal never mutates ledger history automatically.

### BR-WAL-012 — Reconciliation and recovery

Reconciliation verifies:

```text
cached posted balance == signed ledger sum
cached held balance   == active hold sum
available balance     == posted balance - held balance
captured hold         ↔ exactly one checkout debit
order wallet payment  == allocations sum == captured amount
refund restoration    <= original refundable wallet allocation
```

It also detects duplicate/conflicting keys, stale holds, orphan source links,
tenant/currency mismatches, negative or over-held accounts, missing integration
effects, and order/refund allocation differences.

Reconciliation never silently rewrites history. It creates or updates an
idempotent case with severity, evidence, assignment, state, notes, resolution,
and any approved compensating entry.

### BR-WAL-013 — Liability, export, and audit

1. Tenant reporting includes posted/available liability by currency, aging,
   entry type, holds, adjustments, wallet-funded orders/refunds, account state,
   and reconciliation cases.
2. Platform reporting is aggregate by default; record access requires a separate
   permission and access reason.
3. Large reports and exports run on the `exports` queue and are tenant-scoped at
   request and download time.
4. Spreadsheet output neutralizes formula injection.
5. Privileged reads and every value/state-changing command write durable Wallet
   audit events with tenant, actor, action, target, source, correlation ID,
   authorization result, before/after state, and timestamp.

### BR-WAL-014 — Notifications and operations

1. Users are notified after committed credit, debit, restoration, freeze,
   unfreeze, and closure events.
2. Operators are notified of failed capture, stale holds, large adjustments,
   reconciliation mismatches, and recovery cases.
3. Notification delivery is idempotent, queued after commit, and cannot control
   ledger success.
4. Messages omit internal risk notes and unrelated customer/order data.

## 7. Data Requirements

All schema changes are delivered in new reversible migrations; the original
scaffold migrations are not rewritten.

### 7.1 `wallet_accounts`

Add/normalize:

- `public_id`;
- unique `(tenant_id, user_id, currency_id)` replacing the current two-column
  unique;
- `balance DECIMAL(10,2)` and `held_balance DECIMAL(10,2)`;
- positive tiny-integer `status` (`active`, `frozen`, `closing`, `closed`);
- status reason/note and actor morphs;
- `frozen_at`, `closing_at`, `closed_at`, `last_activity_at`, `lock_version`;
- checks for non-negative balance/held balance and held balance not exceeding
  balance where supported, backed by service invariants on every database.

Every Wallet table uses the constitution-mandated cascading tenant foreign key.
User offboarding must use retention-aware restriction/anonymization and must not
independently cascade-delete financial history. Tenant hard deletion requires
the platform's authorized offboarding/export process before the schema cascade.

### 7.2 `wallet_ledger_entries`

Add/normalize:

- `public_id`, `currency_id`;
- positive tiny-integer semantic `entry_type`;
- positive `amount DECIMAL(10,2)`;
- `balance_before`, `balance_after`;
- `idempotency_key`, `source_event_key`, `payload_hash`;
- source morph plus optional source-line/allocation key;
- self-reference `reversal_of_entry_id`;
- actor morph, reason code, description, JSON metadata, correlation ID;
- `effective_at` and `created_at`, with no normal update/delete workflow;
- unique `(tenant_id, idempotency_key)` and
  `(tenant_id, source_event_key)`.

### 7.3 `wallet_holds`

Add/normalize:

- `public_id`, `currency_id`;
- positive `amount DECIMAL(10,2)`;
- positive tiny-integer status (`active`, `captured`, `released`, `expired`);
- idempotency/source-event keys and payload hash;
- explicit cart/order/payment-attempt references;
- `captured_ledger_entry_id`;
- `expires_at`, `captured_at`, `released_at`, `expired_at`;
- release reason, metadata, and correlation ID;
- unique tenant-scoped keys and indexes for account/status and expiry scans.

### 7.4 New entities

| Table | Purpose |
|---|---|
| `wallet_adjustment_requests` | Immutable maker-checker request, decision, and posting link |
| `order_wallet_payments` | One wallet tender record per order/attempt with captured/restored totals |
| `order_wallet_payment_allocations` | Deterministic order-item/vendor allocation and restored amount |
| `wallet_reconciliation_cases` | Idempotent financial mismatch/recovery workflow |
| `wallet_audit_events` | Durable module-local audit evidence while preserving future AuditLog integration |
| `wallet_exports` | Tenant-scoped queued export lifecycle and storage reference |

All persisted enums use positive integer-backed PHP enums and `tinyInteger`
columns. All persisted Booleans use `tinyInteger` restricted to `0/1`.

## 8. Service and Integration Contracts

The module follows `Controller → ServiceInterface → Service → Repository →
Model`. Controllers never access models or repositories directly. Tenant scoping
is centralized in repositories.

Primary contracts:

- `WalletAccountServiceInterface` — own/admin reads and account lifecycle;
- `WalletLedgerServiceInterface` — sole writer of posted value;
- `WalletCheckoutInterface` — preview, reserve, attach order, capture, release;
- `WalletRefundInterface` — refund destination credit and wallet-tender
  restoration;
- `WalletAdjustmentServiceInterface` — request, approve, reject;
- `WalletReportingServiceInterface` — liability, cases, and exports.

Integration rules:

1. Order resolves the producer-owned `WalletCheckoutInterface` and never touches
   Wallet models.
2. Refund resolves `WalletRefundInterface` or dispatches `RefundSucceeded`; the
   effect is idempotent and after-commit safe.
3. Order synchronously invokes Wallet capture before committing its confirmed
   transition. Wallet listeners consume `OrderCancelled`, `OrderFailed`,
   `PaymentFailed`, and `RefundSucceeded` as release/refund/recovery signals.
4. Settlement consumes immutable allocation events, not wallet mutation methods.
5. Unavailable required Wallet integration fails checkout/refund safely; it must
   not create an underpaid order or claim a wallet refund succeeded.

## 9. API Surface

### 9.1 Customer

```http
GET    /api/user/v1/wallet/accounts
GET    /api/user/v1/wallet/accounts/{publicId}
GET    /api/user/v1/wallet/accounts/{publicId}/ledger
POST   /api/user/v1/cart/wallet/preview
PUT    /api/user/v1/cart/wallet
DELETE /api/user/v1/cart/wallet
```

### 9.2 Tenant

```http
GET    /api/tenant/v1/wallet/accounts
GET    /api/tenant/v1/wallet/accounts/{account}
GET    /api/tenant/v1/wallet/accounts/{account}/ledger
POST   /api/tenant/v1/wallet/accounts/{account}/adjustments
GET    /api/tenant/v1/wallet/adjustments
POST   /api/tenant/v1/wallet/adjustments/{adjustment}/approve
POST   /api/tenant/v1/wallet/adjustments/{adjustment}/reject
POST   /api/tenant/v1/wallet/accounts/{account}/freeze
POST   /api/tenant/v1/wallet/accounts/{account}/unfreeze
POST   /api/tenant/v1/wallet/accounts/{account}/begin-closing
POST   /api/tenant/v1/wallet/accounts/{account}/close
GET    /api/tenant/v1/wallet/liability
GET    /api/tenant/v1/wallet/reconciliation-cases
POST   /api/tenant/v1/wallet/exports
```

### 9.3 Platform

```http
GET    /api/admin/v1/wallet/overview
GET    /api/admin/v1/wallet/reconciliation-cases
POST   /api/admin/v1/wallet/accounts/{account}/freeze
POST   /api/admin/v1/wallet/accounts/{account}/unfreeze
```

All controllers use `ApiResponseTrait`; all mutation inputs use Form Requests
with the project-specific `failedValidation()` response; all list endpoints use
resources, collections, and EloquentFilter.

## 10. Permission Catalog

Tenant permissions:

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

Platform permissions:

```text
wallet.overview.show
wallet.reconciliation.show
wallet.accounts.compliance-freeze
wallet.accounts.compliance-unfreeze
```

There is no `vendor_acl.php` because no vendor route is exposed.

## 11. Events, Jobs, and Schedule

Published events include credited, debited, hold created/captured/released/
expired, account frozen/unfrozen/closed, adjustment posted, allocation recorded,
and reconciliation mismatch detected.

| Job | Queue | Schedule/trigger |
|---|---|---|
| `ExpireWalletHoldsJob` | `maintenance` | Every 5 minutes |
| `ReconcileWalletAccountsJob` | `maintenance` | Daily at 02:45 |
| `GenerateWalletLiabilitySnapshotJob` | `maintenance` | Daily at 03:15 |
| `GenerateWalletExportJob` | `exports` | On demand |
| `NotifyWalletTransactionJob` | `default` | After committed domain event |

Jobs are bounded/chunked, tenant-aware, retry-safe, and idempotent. Financial
effects are committed before dependent jobs dispatch.

## 12. Security, Privacy, and Retention

- Use non-sequential public identifiers on customer-facing resources.
- Never accept tenant, balance, held balance, state, actor, source, or computed
  totals from untrusted request fields.
- Rate-limit checkout and privileged commands.
- Bind approval to the exact immutable account, amount, currency, direction,
  reason, requester, and tenant.
- Redact sensitive notes/evidence from logs and notifications.
- Protect export download authorization as strictly as export creation.
- Neutralize spreadsheet formula injection.
- Keep financial history after user profile removal using the project's approved
  anonymization/retention process.
- Treat wallet value as tenant store credit; legal/finance approval is required
  before expiry, fees, reloadability, transfer, withdrawal, or third-party use.

## 13. Implementation Plan

### Phase 1 — Schema correction and module foundation

- Add reversible corrective migrations; do not edit the three original scaffold
  migrations.
- Replace native database enums with positive tiny-integer enums.
- Correct account uniqueness and money precision.
- Add ledger identity/idempotency, held projection, hold lifecycle, adjustment,
  allocation, reconciliation, audit, and export data.
- Add strict types, repositories, interfaces, provider bindings, configuration,
  translations, exceptions, DTOs, and factories.

### Phase 2 — Ledger, account, and read APIs

- Implement the sole ledger writer and locked balance projection updates.
- Implement lazy account creation and own/tenant/platform reads.
- Enforce tenant/currency/status invariants and immutable ledger behavior.

### Phase 3 — Checkout holds and Order/Payment integration

- Implement preview, reserve/replace, release, expiry, capture, and balance math.
- Integrate Wallet after Loyalty/GiftCard and before Payment.
- Persist order wallet payment and per-line/vendor allocations.
- Support wallet-only `system_credit` settlement and mixed gateway remainder.
- Add recovery behavior for wallet/gateway partial failure.

### Phase 4 — Refund and cancellation integration

- Restore wallet-funded allocations on successful refunds.
- Enable explicit gateway-paid refund-to-wallet through Refund's successful
  lifecycle.
- Release uncaptured holds on cancellation/failure.
- Add idempotent after-commit listeners and closed-account recovery cases.

### Phase 5 — Adjustments and lifecycle

- Implement maker-checker requests/decisions/posting.
- Implement freeze, unfreeze, closing, and close invariants.
- Add durable Wallet audit evidence and notifications.

### Phase 6 — Reconciliation, liability, and exports

- Implement reconciliation case creation without silent correction.
- Add tenant liability views, platform aggregate oversight, and queued exports.
- Register expiry/reconciliation/liability schedules.

### Phase 7 — Verification and documentation

- Add PHPUnit unit, feature, integration, concurrency, tenant-isolation,
  idempotency, and recovery tests.
- Register `Modules/Wallet/tests` in `phpunit.xml`.
- Update API docs, Postman collections, module docs, and operational quickstart.

## 14. Verification Requirements

Required test groups:

- schema precision, positive tiny-integer enums, uniqueness, and retention;
- ledger immutability, payload-conflict idempotency, reversal, and bcmath math;
- own/tenant/platform authorization and wrong-tenant `404` behavior;
- concurrent account creation, hold competition, debit-versus-hold, and
  capture-versus-release;
- wallet-only and mixed-tender checkout, zero external remainder, and recovery;
- refund destination credit, wallet tender restoration, partial allocation, and
  duplicate delivery;
- maker-checker separation and concurrent approval;
- freeze/closing/closed state matrix;
- reconciliation mismatch detection without automatic mutation;
- export authorization, tenant isolation, and formula-injection defense.

Tests must be written as part of implementation, but repository policy requires
human confirmation before any test command is executed.

## 15. MVP Scope and Deferred Work

MVP includes the complete closed-loop store-credit lifecycle described in this
document, including mixed checkout, refund integration, maker-checker
adjustments, lifecycle controls, reconciliation, liability reporting, exports,
audit evidence, and notifications.

Deferred:

- GiftCard-to-Wallet and Loyalty-to-Wallet conversions;
- transfers, cross-tenant/cross-currency value, cash-out, top-up, overdraft;
- expiry, breakage, fees, dormancy charges, or negative operational balances;
- dynamic risk scoring or an external compliance engine;
- a general multi-tender orchestration platform beyond the concrete Order,
  Payment, GiftCard, Loyalty, Refund, and Wallet integration required here.

## 16. Success Measures and Definition of Done

- Zero concurrent overspend or duplicate-value incidents in automated scenarios.
- Every posted balance is reproducible from immutable ledger entries.
- Every held balance is reproducible from active holds.
- Every order/refund allocation sums exactly to its wallet financial effect.
- Wrong-tenant access is consistently invisible (`404`).
- Duplicate commands return the original result; conflicting payload reuse is
  rejected and audited.
- Customer balance/history, tenant operations, and platform oversight use the
  correct guards and permissions.
- Stale holds expire within 10 minutes of their due time under normal scheduler
  operation.
- Reconciliation detects seeded mismatches and never silently edits history.
- No external gateway receives a zero-value Wallet remainder.
- No feature code is considered ready until the spec, plan, tasks, issue set,
  implementation, tests, and documentation are reconciled.

## 17. Project Sources

- `.specify/memory/constitution.md`
- `.specify/memory/{tech-stack,project,product}.md`
- `documentation/{architecture,multitenancy,business-rules,api-reference,dependency-map,ecommerce-roadmap,ai-context}.md`
- `documentation/modules/{wallet,order,payment,refund,gift-card,loyalty,settlement-payout}.md`
- `Modules/{Wallet,Order,Payment,Refund,GiftCard,Loyalty,SettlementPayout}/`
- `specs/SPEC-KIT-BACKLOG.md`
