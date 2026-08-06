# Feature Specification: Wallet (Store Credit)

> **Status:** Implemented; convergence validation pending
> **Spec Type:** IMPLEMENT
> **Phase:** 10 — Gift Cards, Loyalty, and Store Wallet
> **Feature ID:** 061
> **Module:** `Modules/Wallet/`
> **Last rewritten:** 2026-08-06

## Overview

Wallet gives each tenant a trustworthy, user-bound store-credit instrument for
refunds, goodwill, controlled adjustments, and checkout payment. Customers can
see and spend their own value; tenant staff can manage value under maker-checker
controls; finance teams can reproduce liability from immutable records.

Wallet is closed-loop, non-transferable store credit. It is not cash, a bank
account, a gift card, loyalty points, a gateway, or a vendor settlement balance.

## Problem / Baseline State

The feature began as a three-table scaffold without the required financial or
tenant-safety architecture. It now contains the planned repository/service/API
slices and cross-module integrations. The 2026-08-06 convergence review fixed
critical transactional and tender-invariant defects. Automated tests and
migration execution remain pending explicit repository-owner approval.

The scaffold cannot satisfy the business requirements:

- the account unique key excludes currency;
- money precision and native database enums conflict with project conventions;
- ledger entries cannot prove balance-before/after, idempotency, source-event,
  actor, currency, or reversal relationships;
- holds cannot expire distinctly, link capture, or survive retries safely;
- financial history can cascade-delete;
- no data exists for adjustments, order allocations, reconciliation, audit, or
  export lifecycle.

The former 061 plan incorrectly concluded that no schema change was required and
reduced Wallet to six requirements. This specification supersedes that plan.

## Outcome

After implementation:

- every tenant/user/currency has at most one Wallet account;
- every posted value change is immutable, attributable, reproducible, and
  exactly once;
- concurrent checkout and administrative commands cannot overspend value;
- wallet-only and mixed-tender orders preserve exact tender allocations;
- successful refunds restore/credit the correct value once;
- manual adjustments require a second actor;
- frozen/closing/closed states enforce defined rules;
- reconciliation detects drift without rewriting financial history;
- all APIs, jobs, exports, and events preserve tenant isolation.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Customer | `user-api` | View own balances/history and apply/remove Wallet at checkout | Own user in resolved tenant/currency |
| Tenant Admin | `tenant-api` | View accounts, request/decide adjustments, manage status, liability, cases, exports | Resolved tenant only |
| Platform Admin | `admin-api` | Aggregate oversight, reconciliation review, compliance freeze/unfreeze | Cross-tenant with explicit permission |
| System | Internal | Refund/restoration credit, reservation lifecycle, reconciliation, notifications | Explicit tenant/user/currency/source |
| Vendor Admin | — | No Wallet capability | None |

## User Scenarios & Testing

### User Story 1 — Trustworthy balance and history (Priority: P1)

As a customer, I want to see my posted, held, and available store credit and its
history so that I can understand exactly what value I can spend.

**Independent Test:** Create two tenants for one logical customer, credit one
tenant/currency, then prove only the correct tenant account and entries are
visible and all displayed balances reconcile.

**Acceptance Scenarios**

1. **Given** a customer has posted credit and an active hold, **When** they view
   the account, **Then** posted, held, and available values use the same currency
   and satisfy `available = posted - held`.
2. **Given** an account belongs to another tenant or user, **When** its public ID
   is requested, **Then** the resource is indistinguishable from a missing one.
3. **Given** the customer has no account in a currency, **When** balance is
   requested, **Then** no monetary value is created.

### User Story 2 — Safe Wallet checkout (Priority: P1)

As a customer, I want to apply some or all available Wallet value at checkout so
that I can reduce or eliminate the external amount without risking duplicate or
stranded charges.

**Independent Test:** Fund an account, preview and reserve value, complete both
a wallet-only order and a mixed Wallet/gateway order, and prove one capture,
correct remainders, allocations, and final balances.

**Acceptance Scenarios**

1. **Given** `100.00` available, **When** two concurrent `80.00` reservations
   compete, **Then** total active holds never exceed `100.00`.
2. **Given** Wallet covers the full eligible remainder, **When** checkout
   completes, **Then** no external gateway receives a zero-value request and the
   order still follows the normal paid-order path.
3. **Given** Wallet covers part of the order, **When** checkout completes,
   **Then** the gateway amount equals the exact remainder and Wallet allocations
   sum to the captured amount.
4. **Given** payment fails before confirmation, **When** failure is processed,
   **Then** the hold releases once with no ledger credit/debit.

### User Story 3 — Correct refund credit and restoration (Priority: P1)

As a customer receiving an approved refund, I want Wallet-funded value restored
and any explicitly selected store-credit refund posted exactly once so that I
receive the correct value without duplicate credit.

**Independent Test:** Refund a mixed-tender, multi-line order partially and in
full, redeliver the success event, and prove each original Wallet allocation is
restored at most once and any gateway-to-Wallet credit remains a distinct effect.

**Acceptance Scenarios**

1. **Given** an order was partly Wallet-funded, **When** a partial refund
   succeeds, **Then** only the refundable Wallet-funded line share is restored.
2. **Given** a gateway-paid refund destination is Wallet, **When** the Refund
   becomes successful, **Then** one separate refund-credit entry is posted.
3. **Given** the same refund success is delivered repeatedly, **When** Wallet
   processes it, **Then** it returns the original effects without added value.
4. **Given** the target account is closed, **When** a required restoration
   arrives, **Then** value is not lost or redirected and a recovery case is
   opened.

### User Story 4 — Controlled manual adjustments (Priority: P2)

As a tenant finance administrator, I want another authorized administrator to
approve my adjustment request so that no single actor can silently change a
customer balance.

**Independent Test:** Request credit and debit adjustments, exercise self-
approval, wrong-tenant approval, duplicate approval, and insufficient available
balance, then prove only one valid second-actor decision posts value.

**Acceptance Scenarios**

1. **Given** an adjustment request, **When** its requester attempts approval,
   **Then** approval is denied with no ledger effect.
2. **Given** an authorized different approver, **When** approval succeeds,
   **Then** the immutable request posts once and retains both actors and evidence.
3. **Given** active holds reserve part of a balance, **When** a manual debit would
   consume held value, **Then** the request cannot post.

### User Story 5 — Account controls and recovery (Priority: P2)

As a tenant or platform operator, I want to freeze, unfreeze, and safely close an
account so that risk can be controlled without erasing or stranding value.

**Independent Test:** Exercise the entire state matrix with new and pre-existing
holds, credits, debits, pending adjustments, balances, and recovery cases.

**Acceptance Scenarios**

1. **Given** a frozen account, **When** a new hold is requested, **Then** it is
   rejected while a pre-existing valid hold may still resolve.
2. **Given** a frozen account, **When** a system restoration or approved credit
   arrives, **Then** it may post and remains auditable.
3. **Given** non-zero balance, active hold, pending adjustment, or blocking case,
   **When** closure is requested, **Then** closure is rejected.

### User Story 6 — Reconciliation and liability oversight (Priority: P2)

As a tenant finance operator, I want liability and mismatch cases by currency so
that I can close the books and investigate drift without hidden correction.

**Independent Test:** Seed ledger/account, hold/account, capture, allocation, and
refund mismatches; run reconciliation; prove stable cases are created and no
financial record is silently changed.

**Acceptance Scenarios**

1. **Given** correct records, **When** reconciliation runs, **Then** no false
   mismatch is created.
2. **Given** a cached balance differs from its ledger, **When** reconciliation
   runs, **Then** a case records expected/actual evidence and history is unchanged.
3. **Given** a tenant export, **When** another tenant attempts access, **Then** the
   file remains inaccessible.

## Functional Requirements

### Account and Isolation

**REQ-061-001:** The system MUST maintain at most one account per tenant, user,
and currency; accounts from different tenants or currencies are independent.

- Acceptance: concurrent creation produces one account and never combines value.

**REQ-061-002:** Tenant context MUST come only from trusted resolved context.
Every record, command, query, lock, job, event, export, cache key, and metric MUST
retain tenant identity; inaccessible resource IDs MUST return `404`.

- Acceptance: cross-tenant positive and negative tests show no existence or data
  leakage.

**REQ-061-003:** Money MUST be represented as canonical two-decimal values in a
single currency; amount-bearing commands MUST reject zero, negative, excessive-
precision, mismatched-currency, and out-of-range values before mutation.

- Acceptance: no Wallet calculation uses a binary floating-point amount.

### Ledger and Idempotency

**REQ-061-004:** Every posted value change MUST create one immutable semantic
ledger entry containing amount, direction, balance before/after, source,
source-event key, idempotency key, actor, reason, currency, and effective time.

- Acceptance: current balance is reproducible from entries and posted entries
  cannot be edited or deleted through application workflows.

**REQ-061-005:** Corrections MUST use compensating entries linked to the original
entry; history MUST never be rewritten.

- Acceptance: reversal changes balance once while both original and compensation
  remain visible.

**REQ-061-006:** Repeating an identical financial command MUST return the original
result; reusing its key with a different canonical payload MUST fail and create
audit evidence.

- Acceptance: duplicate delivery adds no value and payload conflict cannot be
  mistaken for a retry.

### Balance and History

**REQ-061-007:** Customer and authorized admin reads MUST expose posted, held,
available balance, currency, state, last activity, and paginated semantic history
without exposing internal risk notes or unrelated user information.

- Acceptance: `available = posted - held` for every response.

### Reservation and Checkout

**REQ-061-008:** Wallet preview MUST be side-effect-free and MUST calculate the
maximum eligible amount only after pricing, tax, shipping, Loyalty, and GiftCard
effects are known.

- Acceptance: repeated preview changes neither holds nor ledger.

**REQ-061-009:** Applying Wallet MUST create or idempotently replace one active,
time-limited hold for the checkout attempt while ensuring active holds never
exceed posted balance.

- Acceptance: concurrent reservations cannot overspend.

**REQ-061-010:** Hold capture MUST post one full checkout debit and transition the
hold once; release and expiry MUST restore availability without a ledger credit.

- Acceptance: capture-versus-release/expiry races have one terminal winner.

**REQ-061-011:** Wallet MUST support partial and full eligible tender. External
Payment MUST receive only a positive remainder; zero remainder MUST follow the
normal internal paid-order path without an external driver call.

- Acceptance: Wallet amount plus all other tender amounts equals the persisted
  payable order total exactly.

**REQ-061-012:** Captured Wallet tender MUST be allocated deterministically across
order items/vendors and MUST retain an exact link to the hold and debit entry.

- Acceptance: allocation totals equal capture total and deterministic rounding
  absorbs the final remainder on one eligible line.

### Refunds and Restorations

**REQ-061-013:** A successful refund MUST restore the un-restored Wallet-funded
share derived from the original per-line allocations exactly once.

- Acceptance: partial and repeated refunds never restore more than originally
  funded by Wallet.

**REQ-061-014:** When a successful refund explicitly chooses Wallet for value
originally paid through another tender, Wallet MUST post one separate refund
credit linked to that decision.

- Acceptance: destination credit is distinguishable from Wallet-tender
  restoration and duplicate success cannot repeat either.

**REQ-061-015:** Wallet MUST release uncaptured holds on order/payment failure or
cancellation and MUST route closed-account restoration or spent-credit reversal
problems into an explicit recovery case.

- Acceptance: failure cannot strand held value or silently lose value.

### Adjustments and Account Lifecycle

**REQ-061-016:** Every manual adjustment MUST use an immutable request and a
decision by a different authorized actor; approval MUST revalidate account state,
amount, limits, currency, and available balance immediately before posting.

- Acceptance: self-approval and duplicate/concurrent approval post nothing or
  one effect respectively.

**REQ-061-017:** Frozen accounts MUST reject new holds/debits while allowing
pre-existing hold resolution, system refund/restoration credits, and approved
manual credits. Closing blocks new operations; closed blocks all new value.

- Acceptance: all operations match the documented state matrix.

**REQ-061-018:** Closure MUST require zero posted balance, zero held balance, no
pending adjustment, and no blocking recovery/reconciliation case; history MUST
remain retained and readable.

- Acceptance: no account closes with unresolved liability.

### Reconciliation, Reporting, Audit, and Operations

**REQ-061-019:** Reconciliation MUST compare account projections with ledger and
hold authorities, capture pairs, order allocations, and refund restoration
headroom. It MUST create stable cases and MUST NOT silently correct history.

- Acceptance: seeded differences create evidence-rich cases while financial rows
  remain unchanged.

**REQ-061-020:** Authorized tenant users MUST see liability and operational
reporting by currency; platform users MUST receive aggregate views by default;
large exports MUST be asynchronous and tenant-protected at creation and download.

- Acceptance: report totals reconcile to ledger/hold facts as of their timestamp.

**REQ-061-021:** Privileged reads, financial commands, state commands, approvals,
reconciliation resolution, and exports MUST write durable audit evidence. User
and operator notifications MUST dispatch after commit and MUST NOT govern ledger
success.

- Acceptance: every successful or denied privileged value path can be attributed
  to tenant, actor/system, source, reason, and correlation ID.

**REQ-061-022:** Expired holds MUST normally become available within ten minutes
of their due time, and nightly reconciliation MUST cover all active accounts in
bounded retry-safe work.

- Acceptance: scheduler retry or duplicate execution does not repeat financial
  effects.

## Success Criteria

- **SC-001:** Automated concurrency scenarios produce zero negative balances,
  over-held accounts, or duplicate captures.
- **SC-002:** 100% of seeded ledger/hold/allocation mismatches are detected and
  0% are silently corrected.
- **SC-003:** Every completed financial effect has an immutable source and actor/
  system attribution and can be reproduced from authoritative records.
- **SC-004:** Wallet-only checkout sends zero requests to external gateway
  drivers; mixed checkout charges the exact positive remainder.
- **SC-005:** Duplicate command/event delivery produces zero additional value;
  altered payload reuse is rejected.
- **SC-006:** Wrong-tenant record access returns `404` in every surface.
- **SC-007:** Under normal scheduler operation, overdue active holds are resolved
  within ten minutes.
- **SC-008:** A refund can never restore/credit more Wallet value than the
  successful refund and original tender allocations authorize.

## Tenant Isolation Rules

- All Wallet-owned rows are tenant-scoped and manually filtered until the global
  tenant scope exists.
- Every Wallet-owned `tenant_id` foreign key cascades on an explicitly authorized
  tenant hard delete as required by the constitution; non-tenant financial
  relationships cannot independently erase Wallet history.
- Repositories centralize tenant predicates; services pass explicit resolved
  tenant context.
- Child records repeat tenant/currency where direct filtering and invariant
  validation require it.
- `tenant_id`, user ownership, actors, status, balances, sources, and computed
  totals are never mass-assigned from untrusted requests.
- Vendor Admin has no route, ACL, account, ledger, export, or reporting access.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|---|---|---|
| WalletAccount | Posted/held projections for one user/currency | Yes |
| WalletLedgerEntry | Immutable posted value event | Yes |
| WalletHold | Time-limited checkout reservation | Yes |
| WalletAdjustmentRequest | Maker-checker command and decision | Yes |
| OrderWalletPayment | Captured Wallet tender for an order | Yes |
| OrderWalletPaymentAllocation | Item/vendor funding and restoration headroom | Yes |
| WalletReconciliationCase | Mismatch/recovery investigation | Yes |
| WalletAuditEvent | Durable Wallet audit evidence | Yes |
| WalletExport | Queued export lifecycle | Yes |

## Reference Modules

- `Loyalty` — current producer-owned checkout/refund contracts, immutable ledger,
  reservations, maker-checker, reconciliation, and local audit patterns.
- `GiftCard` — durable reservation/capture/restoration and liability patterns.
- `Order` — checkout orchestration, immutable snapshots, order lifecycle events,
  and current Loyalty/GiftCard integration points.
- `Payment` — positive external remainder and `system_credit` settlement.
- `Refund` — successful refund authority, item allocation, and after-commit event.
- `SettlementPayout` — deterministic signed allocation and source-event patterns.

## Documentation Sources

- `documentation/Feature Business Requirements/wallet-business-requirements-and-implementation-plan.md`
- `documentation/modules/wallet.md`
- `documentation/{architecture,multitenancy,business-rules,api-reference,dependency-map,ecommerce-roadmap,ai-context}.md`
- `documentation/modules/{order,payment,refund,gift-card,loyalty,settlement-payout}.md`
- `.specify/memory/{constitution,tech-stack,project,product}.md`
- `specs/SPEC-KIT-BACKLOG.md`
- live modules listed under Reference Modules

## Edge Cases

- two workers create the first account or first credit simultaneously;
- retry key is reused with changed amount, currency, account, or source;
- hold expires while capture begins;
- release and capture race;
- manual debit races with a checkout hold;
- freeze/closing races with hold creation or capture;
- gateway succeeds but Wallet capture fails;
- Wallet capture succeeds but downstream confirmation acknowledgement fails;
- order failure/cancellation event arrives repeatedly or out of order;
- refund succeeds twice, includes repeated item lines, or spans mixed tenders;
- required restoration targets a closed account;
- erroneous credit is reversed after the customer spent some value;
- reconciliation runs while legitimate posting occurs;
- tenant/user is offboarded while retained financial history exists;
- export requester loses permission before download.

## Assumptions

- Default hold TTL is 30 minutes; processing cadence is every five minutes.
- Capture is full only; requested value is changed by replacing the active hold
  before capture.
- Tender order is pricing/tax/shipping, Loyalty, GiftCard, Wallet, gateway.
- Original per-line tender allocations govern refund restoration; deterministic
  largest-remainder rounding assigns the final cent to the last eligible line.
- Every manual adjustment requires a separate approver.
- No Wallet value expires and no operational negative balance is allowed.
- Wallet writes module-local audit evidence even before a shared AuditLog
  integration is available.

## Dependencies

- **Requires:** Tenant, User, Currency, Cart, Order, Payment, Refund,
  Notification.
- **Integrates with:** GiftCard and Loyalty ordering; SettlementPayout allocation
  events.
- **Enables:** refund-to-store-credit, Wallet checkout, Wallet liability and
  finance reconciliation.

## Out of Scope

- user-to-user transfer, cross-tenant balance, coalition Wallet;
- cash withdrawal, cash equivalence, top-up/reload, third-party spending;
- overdraft, credit, negative operational balance;
- cross-currency conversion;
- fees, dormancy, breakage, or expiry;
- GiftCard-to-Wallet or Loyalty-to-Wallet conversion;
- external risk/compliance engine;
- vendor Wallet access;
- automatic reconciliation correction.

## Clarifications

_(No critical ambiguities required a user question. Former open decisions were
resolved from the project constitution, current sibling implementations, and the
rewritten Wallet business requirements; the resolved defaults are recorded under
Assumptions and Functional Requirements.)_
