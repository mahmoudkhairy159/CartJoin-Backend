# Research: Wallet (Store Credit)

**Feature:** `061-wallet`
**Date:** 2026-08-06
**Status:** Complete — no unresolved planning clarification

## R1 — Money representation

**Decision:** Use canonical two-decimal strings, `DECIMAL(10,2)` storage, and
bcmath for every calculation.

**Rationale:** This is the project's explicit money convention and matches
Order, Payment, Refund, GiftCard, and Loyalty integration values.

**Alternatives considered:** Integer minor units were rejected because they
conflict with the repository convention and would force conversions at every
existing integration; floats were rejected for correctness.

## R2 — Account identity and multi-currency

**Decision:** Unique `(tenant_id, user_id, currency_id)`.

**Rationale:** Currency is part of monetary identity. The scaffold's two-column
unique prevents supported multi-currency accounts and could mix denominations.

**Alternatives considered:** One account per tenant/user was rejected; implicit
tenant default currency was rejected because Order/Refund carry explicit
currency.

## R3 — Posted, held, and available values

**Decision:** Store cached posted `balance` and cached `held_balance` on the
account. The immutable ledger and active holds are authoritative.

**Rationale:** Checkout needs a fast strongly consistent read and one locked row
for safe compare/update. Nightly reconciliation can independently recompute both
projections.

**Alternatives considered:** Summing the ledger/holds on every request was
rejected for hot-path cost; provisional debit ledger entries were rejected
because release would create misleading compensating money movements.

## R4 — Ledger amount and type

**Decision:** Store a positive amount plus a positive integer semantic entry type
whose enum determines credit/debit direction; store balance before and after.

**Rationale:** Semantic types support reporting and prevent ambiguous generic
credit/debit rows while preserving simple bcmath invariants.

**Alternatives considered:** Signed amount alone was rejected as less explicit;
database-native enum was rejected by project convention.

## R5 — Idempotency

**Decision:** Require `(tenant_id, idempotency_key)` and
`(tenant_id, source_event_key)` uniqueness plus a canonical payload hash.

**Rationale:** A key alone cannot distinguish safe retry from malicious/buggy
reuse with a changed amount or account.

**Alternatives considered:** Source morph uniqueness was rejected because one
source can produce restoration and destination-credit effects; global keys were
rejected because tenants are independent.

## R6 — Concurrency and lock order

**Decision:** For value/hold mutation, lock WalletAccount first, then the target
hold/adjustment/allocation row; perform validation and writes in one transaction.

**Rationale:** One consistent order reduces deadlock risk and makes posted/held
invariants observable under the same lock.

**Alternatives considered:** Cache/distributed lock alone was rejected because
the database is the financial authority; optimistic-only retries were rejected
for capture/release races.

## R7 — Hold lifecycle

**Decision:** Active, captured, released, expired; 30-minute default TTL; five-
minute sweeper; full capture only.

**Rationale:** Explicit expiry separates safety-net cleanup from user/system
release. Full capture avoids hidden remainder semantics; the hold can be replaced
idempotently before capture.

**Alternatives considered:** Released-as-expired was rejected for operations;
partial capture was deferred as unnecessary MVP complexity.

## R8 — Tender ordering

**Decision:** Server pricing/tax/shipping → Loyalty adjustment → GiftCard → Wallet
→ external Payment.

**Rationale:** This matches the current Order integration direction and keeps
Wallet as tender rather than a discount. Payment receives only the positive
remainder.

**Alternatives considered:** Wallet before GiftCard was rejected because the
rewritten GiftCard/Loyalty designs already establish their integration points;
Wallet as a Pricing stage was rejected because it is not price reduction.

## R9 — Wallet-only settlement

**Decision:** Reuse Payment's existing `system_credit` settlement path when the
external remainder is `0.00`; never call an external driver with zero.

**Rationale:** Order confirmation, inventory, invoice, and notification flows
already depend on normal paid-order events.

**Alternatives considered:** Confirming Order directly from Wallet was rejected
as a second payment state path; creating a fake COD payment was rejected because
it distorts cash reporting.

## R10 — Order allocation

**Decision:** Persist one order-wallet payment and per-order-item/vendor
allocations. Calculate proportional shares with bcmath and let the last eligible
line absorb the remainder.

**Rationale:** Refund and SettlementPayout require deterministic source facts;
recalculation later from mutable data is unsafe.

**Alternatives considered:** Header-only amount was rejected because partial
multi-vendor refunds become ambiguous.

## R11 — Refund effects

**Decision:** Model restoration and refund-destination credit as separate effects
with separate source-event keys. Both occur only after Refund succeeds.

**Rationale:** Wallet-funded value is restoration of original tender; returning
gateway-paid value as Wallet is a new store-credit liability. Combining them
breaks traceability and headroom rules.

**Alternatives considered:** Credit at refund request/approval was rejected
because Refund can still fail; treating all refund value as restoration was
rejected for mixed tender.

## R12 — Integration ownership

**Decision:** Wallet owns typed `WalletCheckoutInterface` and
`WalletRefundInterface`; Order/Refund consume them. Refund also publishes its
existing `RefundSucceeded` event, and Wallet listeners remain idempotent.

**Rationale:** Producer-owned contracts prevent consumers from reaching into
Wallet models while keeping Wallet authoritative for its invariants.

**Alternatives considered:** String container ports were rejected for weak
contracts; direct model imports were rejected by module boundaries.

## R13 — Adjustment authorization

**Decision:** Every manual credit/debit requires maker-checker approval by a
different actor with a separate permission.

**Rationale:** This is simpler to reason about and safer than threshold-dependent
single-actor posting for financial value.

**Alternatives considered:** Immediate below-threshold adjustments were rejected
for MVP; external step-up authentication was deferred because the platform has
no established contract for it.

## R14 — Account lifecycle

**Decision:** Active, frozen, closing, closed. Freeze blocks new holds/debits but
allows system restoration/refund and approved credit. Close requires zero
posted/held balance and no pending/blocking workflow.

**Rationale:** Existing holds and owed refunds must resolve without allowing new
spend. A closing state makes liability disposition explicit.

**Alternatives considered:** Direct active→closed was rejected; silently creating
a replacement account for a closed unique identity was rejected.

## R15 — Negative recovery

**Decision:** Operational balance never becomes negative. If erroneous value was
spent, freeze the account and create a recovery/reconciliation case; only an
approved compensating policy may offset later value.

**Rationale:** Silent negative balances introduce credit/overdraft semantics
outside scope.

**Alternatives considered:** Unbounded negative ledger was rejected; deleting or
editing original credit was rejected by immutability.

## R16 — Audit

**Decision:** Store durable `wallet_audit_events` and optionally forward to a
future shared AuditLog contract.

**Rationale:** Financial audit cannot depend on an unavailable/scaffold-only
module. Loyalty already demonstrates a module-local audit pattern.

**Alternatives considered:** Application logs alone were rejected as insufficient
durable business evidence.

## R17 — Financial retention

**Decision:** Keep the constitution-mandated cascade on every Wallet `tenant_id`
foreign key; use restrict/null semantics for user/account/order/refund/source
relationships plus retention-aware offboarding/export before tenant hard delete.

**Rationale:** Principle V controls tenant-owned schema. Outside an authorized
tenant hard delete, removing a user/order/source cannot erase financial evidence.

**Alternatives considered:** Restricting `tenant_id` was rejected as a
constitutional violation; cascading from user/order/source was rejected; hard-
copied user PII in every row was rejected for privacy.

## R18 — Reconciliation

**Decision:** Reconciliation creates/upserts cases and never edits financial
authority automatically.

**Rationale:** Drift is evidence of a bug or integration failure. Silent repair
would destroy evidence and can create additional value.

**Alternatives considered:** Auto-setting balance to the ledger sum was rejected;
log-only detection was rejected because it lacks ownership and resolution state.

## R19 — Deferred conversions and regulated capabilities

**Decision:** Defer GiftCard/Loyalty conversion, transfer, top-up, cash-out,
expiry, fees, overdraft, and cross-currency conversion.

**Rationale:** Current sibling modules redeem directly and expose no stable
conversion contracts; regulated/general-purpose capabilities materially expand
scope.

**Alternatives considered:** Including conversion in MVP was rejected because it
adds cross-ledger saga/compensation without a present product need.

## R20 — Tests and execution

**Decision:** Plan PHPUnit unit/feature/integration/concurrency tests and register
the module suite, but do not execute tests without explicit human confirmation.

**Rationale:** Constitution requires testability; repository instructions reserve
test execution approval to the user.

**Alternatives considered:** Omitting tests was rejected; running them
automatically was rejected by repository policy.
