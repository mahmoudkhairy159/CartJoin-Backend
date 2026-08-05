# Feature Specification: Secure Tenant Gift Cards

> **Status:** Rewritten — ready for human review<br>
> **Spec Type:** IMPLEMENT<br>
> **Feature ID:** 059<br>
> **Module:** `Modules/GiftCard`<br>
> **Source:** `gift-card-business-requirements-and-implementation-plan.md`

## Overview

Tenants need to sell or deliberately issue secure digital gift cards, let customers apply them as payment tender, prevent concurrent overspending, restore eligible value after refunds, and reconcile the resulting financial liability. The current module is only an unsafe scaffold: it stores redeemable codes in plaintext, has an incomplete ledger, no reservations/policies/idempotency, and no compliant application stack.

This feature implements purchased and compensatory digital gift-card instruments. Generic store credit, refund credit, goodwill balances, and loyalty conversion remain owned by Wallet.

## Clarifications

### Session 2026-07-10 (superseded where noted)

- The former choice to exclude purchased gift cards from MVP is superseded by the project roadmap and rewritten business requirements: digital purchased cards are in MVP.

### Session 2026-08-05

- **Ownership:** Wallet exclusively owns generic store/refund credit; GiftCard restores only original gift-card tender and may issue compensatory gift-card instruments.
- **Checkout semantics:** Gift-card value is payment tender after discounts, tax, and shipping—not a pre-tax discount stage.
- **Concurrency:** A read-only quote preview is insufficient. Order placement requires a durable reservation that is consumed, released, or expired.
- **Code security:** Plaintext database codes and query-string balance checks are rejected; use tenant-scoped keyed digest lookup, masking, POST validation, and safe cart references.
- **Money:** Project-standard `DECIMAL(10,2)` plus bcmath strings is authoritative; integer minor-unit and float designs are excluded.
- **Expiry:** Conservative default is no expiry until an approved tenant policy permits it.

No unresolved clarification markers remain. Jurisdictional values and commercial limits are tenant policy inputs with conservative defaults, not architecture blockers.

## User Scenarios and Testing

### User Story 1 — Purchase, activate, deliver, and claim a gift card (P1)

As a customer, I want a paid gift-card purchase to create and securely deliver spendable value exactly once, so the recipient can claim it without exposing the code.

**Independent test:** Create a gift-card purchase, send duplicate paid events, verify one activation credit and one instrument, verify no activation on failed payment, deliver a masked notification, and claim idempotently in the correct tenant.

**Acceptance scenarios**

1. **Given** a pending gift-card purchase, **when** Payment confirms it paid, **then** the card activates once and its opening ledger credit equals face value.
2. **Given** the same paid source event is retried, **when** activation runs again, **then** it returns the original result without adding value.
3. **Given** a failed/cancelled purchase payment, **then** no spendable value or delivery is created.
4. **Given** an active delivered card, **when** the authenticated recipient claims it in the issuing tenant, **then** ownership is set once and the action is audited.
5. **Given** a raw code, **then** it is absent from normal database fields, URLs, logs, exports, audit metadata, and notification previews.

### User Story 2 — Apply and reserve gift-card tender at checkout (P1)

As a customer, I want to apply one or more cards and reserve available value when placing an order, so my external payment remainder is accurate and no other checkout can spend the same funds.

**Independent test:** Apply two valid same-currency cards, quote without mutation, place an order to reserve value, race another reservation, and prove active reservations never exceed available balance.

**Acceptance scenarios**

1. **Given** a valid card in the current tenant/currency, **when** it is applied, **then** the cart stores only a safe reference and shows a contribution capped by the payable total.
2. **Given** discounts, tax, and shipping, **then** gift-card tender reduces only the remaining payment amount and does not change taxable totals.
3. **Given** concurrent placement attempts, **when** they reserve more than available balance, **then** locking permits only the available total to be reserved.
4. **Given** a stale quote or expired/suspended card, **when** reservation is attempted, **then** placement fails cleanly without a debit.
5. **Given** a fully card-covered order, **then** Payment uses its synthetic `system_credit` settlement and makes no gateway charge.

### User Story 3 — Consume, release, and expire reservations (P1)

As the order workflow, I need idempotent reservation resolution so confirmed orders debit cards once and failed/abandoned orders return held value.

**Independent test:** Consume a reservation twice, release another twice, expire a stale hold, and verify exactly one ledger debit or release transition with no negative balance.

**Acceptance scenarios**

1. A confirmed order consumes each reservation once, appends a debit, and creates an order redemption linked to that debit.
2. Failure/cancellation before consumption releases the hold without creating redemption debit.
3. A scheduled expiry releases stale active reservations safely during a race with consumption.
4. Multiple cards are consumed in deterministic application order with deterministic rounding.

### User Story 4 — Restore eligible value after refund (P1)

As a customer, I want the gift-card-funded portion of an eligible refund restored to the original cards exactly once.

**Independent test:** Refund a mixed-tender order twice and verify each card is credited no more than its original redemption less prior restoration; verify refund-to-wallet uses Wallet instead.

**Acceptance scenarios**

1. Restoration follows original tender allocations and cannot exceed each card's net redeemed amount.
2. Duplicate source events reuse the original restoration result.
3. Restoration is a compensating ledger credit; prior rows are immutable.
4. Generic refund/store credit is not created in GiftCard.

### User Story 5 — Administer cards and policies safely (P2)

As a tenant finance admin, I want to issue compensatory cards and control policies/statuses with permissions and audit evidence.

**Independent test:** Exercise guard/permission failures, issue with idempotency, update a policy, suspend/cancel a card, and verify wrong-tenant IDs return 404 and codes remain masked.

**Acceptance scenarios**

1. Issuance requires tenant context, positive amount, enabled currency, reason, actor, permission, and idempotency key.
2. Invalid state transitions and terminal-state overwrites are rejected.
3. Policy snapshots preserve issue-time terms.
4. Vendor admins have no routes or permissions.

### User Story 6 — Reconcile liability and investigate exceptions (P2)

As a tenant finance admin, I want liability, aging, and reconciliation output by currency so balances are auditable.

**Independent test:** Build a fixture containing active/reserved/redeemed/restored/expired value and verify report totals reconcile to the ledger and active reservations; exports are queued and masked.

**Acceptance scenarios**

1. Reports separately total issued, available, reserved, redeemed, restored, expired, and cancelled value per tenant/currency.
2. Reconciliation identifies any mismatch among cached balance, ledger, reservations, and redemptions.
3. Platform oversight is aggregated/masked by default.
4. Export request and download both recheck authorization and neutralize spreadsheet formulas.

## Edge Cases

- Same digest under two tenants remains isolated; a foreign-tenant code produces the generic invalid response.
- Card expires or is suspended between preview and reservation.
- Reservation expiry races confirmation/consumption.
- Payment paid event or refund event arrives more than once or out of order.
- Customer applies the same card twice or uses more cards than tenant policy permits.
- Mixed tender has a rounding remainder or zero gateway remainder.
- Cancellation, expiry, redemption, and restoration race on the same card.
- Recipient email changes after delivery; email is never accepted as ownership proof.
- Legacy scaffold rows contain plaintext codes or `store_credit`/`promotional` types.
- Tenant offboarding must preserve financial history according to retention rules instead of cascade erasure.

## Functional Requirements

### Isolation and security

- **FR-001:** Every GiftCard query/command/job/report MUST use resolved tenant context; tenant identifiers from request bodies MUST be ignored/rejected.
- **FR-002:** Wrong-tenant resource access MUST return 404; bearer-code failures MUST return one generic invalid response.
- **FR-003:** Code generation MUST use a cryptographically secure random source and store only tenant-scoped keyed digest plus masked display fragments after delivery.
- **FR-004:** Raw codes MUST NOT appear in URLs, logs, events, jobs, exports, audit metadata, exceptions, analytics, or previews.
- **FR-005:** Validation MUST use POST, multi-signal throttling, and non-secret security telemetry.

### Instrument and ledger

- **FR-006:** Each instrument MUST have one tenant, currency, public identifier, lifecycle state, policy snapshot, and cached ledger balance.
- **FR-007:** Money MUST use `DECIMAL(10,2)` and bcmath string operations; floats are prohibited.
- **FR-008:** Ledger entries MUST be append-only, signed, currency-matched, and record balance before/after, idempotency/source keys, actor/reference, and effective time.
- **FR-009:** Cached balance MUST reconcile to ledger and MUST never become negative.
- **FR-010:** Financial commands MUST be idempotent within tenant scope.

### Issuance and lifecycle

- **FR-011:** Purchased cards MUST remain non-spendable until an authoritative Payment paid/captured event activates them exactly once.
- **FR-012:** Delivery MUST occur asynchronously after activation commit; delivery failure MUST preserve value and enter retry/support flow.
- **FR-013:** Claim MUST be authenticated, tenant-scoped, auditable, non-transferable, and idempotent.
- **FR-014:** Tenant compensatory issuance MUST require ACL permission, positive amount, enabled currency, reason, actor, and idempotency key.
- **FR-015:** Lifecycle transitions MUST enforce `pending_payment`, `pending_activation`, `active`, `depleted`, `expired`, `cancelled`, and `suspended`; reservation is not a card state.

### Checkout and orders

- **FR-016:** Cart application MUST persist only a safe reference/token and MUST NOT mutate value during quote preview.
- **FR-017:** Gift-card tender MUST apply after discounts, tax, and shipping and MUST only reduce the external-payment remainder.
- **FR-018:** Order placement MUST reserve under a transaction and row lock; total active reservations MUST NOT exceed current balance.
- **FR-019:** Confirmation MUST consume reservations exactly once and append debit/order-redemption records; failure MUST release them.
- **FR-020:** Stale reservations MUST be expired by a scheduled idempotent job.
- **FR-021:** Fully covered orders MUST use Payment's `system_credit` settlement path.

### Refunds, administration, reporting

- **FR-022:** Refund restoration MUST credit original cards exactly once and never exceed net original redemption.
- **FR-023:** Generic store/refund credit MUST be delegated to Wallet and MUST NOT create a GiftCard store-credit balance.
- **FR-024:** Admin/Tenant routes MUST use their JWT guard and custom ACL; vendor surface MUST remain empty.
- **FR-025:** Policies MUST cover amounts/denominations, expiry, stacking/card limits, reservation TTL, refundability, and notifications; issue-time values MUST be snapshotted.
- **FR-026:** Liability/reconciliation MUST operate per tenant/currency and distinguish issued, available, reserved, redeemed, restored, expired, and cancelled value.
- **FR-027:** Long-running exports/reconciliation MUST be queued; financial/privileged activity MUST be audited with masked identifiers.
- **FR-028:** Repositories MUST centralize manual tenant filters pending the global tenant-scope feature.
- **FR-029:** Existing plaintext-code and legacy type data MUST have a documented, reversible migration/quarantine strategy.

## Key Entities

- **GiftCard:** Stored-value instrument and cached ledger projection.
- **GiftCardTransaction:** Immutable monetary event.
- **GiftCardReservation:** Checkout hold and resolution state.
- **OrderGiftCardRedemption:** Order/card/transaction allocation and restoration tracking.
- **GiftCardPolicy:** Tenant issuance, usage, expiry, and notification rules.

## Dependencies

**Required producers/consumers:** Tenant, User, Currency, Product, Cart, Order, Payment, Refund, Notification.<br>
**Downstream/optional integrations:** Reports, AuditLog, SettlementPayout.<br>
**Explicit boundary:** Wallet owns store/refund credit; Loyalty and Promotion own their incentive domains.

## Assumptions

- MVP is digital only and authenticated-user based; guest and physical/POS flows are deferred.
- Cross-currency and cross-tenant redemption are rejected.
- No expiry/fees apply unless an approved tenant policy enables them.
- Commercial limits are configurable and seeded conservatively.
- Raw code recovery after initial delivery is not guaranteed; resend/reissue follows a controlled secure process.

## Out of Scope

- Wallet/store credit, promotional credit, loyalty conversion;
- physical cards, POS, reload, transfer, cash-out, resale;
- guest purchase/claim/redemption;
- currency conversion or universal cards;
- automatic legal/jurisdiction decisions;
- implementation changes to consumer modules beyond defined integration contracts/tasks.

## Success Criteria

- **SC-001:** All negative tenant-isolation scenarios disclose or mutate zero foreign-tenant records.
- **SC-002:** Concurrency scenarios produce zero overdrafts and zero duplicate financial postings.
- **SC-003:** 100% of fixture balances reconcile to ledger and active reservations, with every mismatch reported.
- **SC-004:** 100% of refund restorations are bounded by original card-funded allocations and remain idempotent under retries.
- **SC-005:** A fully card-funded order reaches paid without a gateway charge or false cash revenue.
- **SC-006:** Raw codes are absent from persistent logs, URLs, routine database fields, exports, and telemetry in verification scenarios.
- **SC-007:** Authorized users can validate/apply a usable card and see the updated payment remainder within the normal checkout response target.
- **SC-008:** Liability by tenant/currency is reproducible from immutable financial records.
