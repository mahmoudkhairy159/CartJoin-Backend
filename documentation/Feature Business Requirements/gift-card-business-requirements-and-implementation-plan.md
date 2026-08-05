# Gift Card Business Requirements and Delivery Plan

**Status:** Reviewed and replanned for Spec Kit feature `059-gift-card`<br>
**Module:** `Modules/GiftCard`<br>
**Spec type:** IMPLEMENT — the module contains an unsafe/incomplete scaffold, not usable business logic<br>
**Authoritative precedence:** `.specify/memory/constitution.md` → project documentation → this document → existing scaffold

## 1. Purpose

GiftCard manages tenant-funded, fixed-currency stored-value instruments that are purchased or deliberately issued as gift cards, securely delivered or claimed, reserved during checkout, redeemed as payment tender, restored after eligible cancellations/refunds, and reconciled as a financial liability.

The outcome is a secure and auditable gift-card capability that cannot leak value across tenants, cannot be double-spent, and does not duplicate the Wallet module.

## 2. Domain Boundary

### GiftCard owns

- digital purchased gift cards, including recipient delivery and claim;
- tenant-issued compensatory gift cards when the business intentionally creates a gift-card instrument;
- secure bearer-code generation, lookup, masking, validation, throttling, and suspension;
- a per-instrument append-only monetary ledger;
- checkout reservations, consumption, release, and expiry;
- restoration to the original gift-card instruments after cancellation/refund;
- expiry/cancellation rules and issue-time policy snapshots;
- tenant liability, aging, breakage, reconciliation, and security reporting;
- producer-owned contracts/events used by Cart, Order, Payment, Refund, Notification, Reports, and SettlementPayout.

### GiftCard does not own

- refund credit, goodwill balances, loyalty conversion, or generic user store credit: `Modules/Wallet` owns these;
- price, coupon, promotion, tax, shipping, or commission calculation;
- external payment capture for buying a gift card;
- order state transitions or refund approval;
- vendor wallets or direct vendor payouts;
- physical/POS cards, cash withdrawal, reloadability, resale, or cross-tenant cards in MVP;
- promotional campaign credit in MVP; Promotion/Loyalty/Wallet own their respective incentives.

## 3. Actors and Scope

| Actor | Guard | Allowed capabilities | Scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Aggregate oversight, reconciliation exceptions, security alerts | Cross-tenant only with explicit platform permissions; masked data by default |
| Tenant Admin / Finance Admin | `tenant-api` | Policy, issuance, suspension/cancellation, liability, reconciliation, export | Resolved tenant only |
| Customer | `user-api` | Purchase, claim, view owned cards, prove possession, apply/remove at checkout | Resolved tenant and own/proven instruments |
| System | Internal | Activate, deliver, reserve, consume, release, restore, expire, reconcile | Explicit tenant plus idempotent source event |
| Vendor Admin | `vendor-api` | None | Gift cards are tenant-funded tender; vendor settlement consumes order allocations only |

Every lookup is tenant-scoped before ownership or permission checks. Wrong-tenant resource access returns `404`; code entry returns the same generic invalid response for missing, foreign-tenant, cancelled, suspended, or expired codes.

## 4. MVP Decisions

1. MVP includes digital purchased gift cards and tenant-issued compensatory gift cards.
2. Store credit remains exclusively in Wallet; the legacy `store_credit` GiftCard type is migrated/deprecated rather than exposed as new behavior.
3. One card has one currency. Cross-currency redemption is rejected.
4. Purchased cards are represented by the Product/Cart/Order flow as a non-inventory, non-shippable gift-card product, but value activates only after Payment confirms the purchase.
5. A recipient must claim a delivered bearer card before authenticated account-only views, but full-code proof may be used to apply an unclaimed card at checkout.
6. Multiple cards may be used in deterministic application order, capped by the payable amount.
7. Gift-card value is payment tender after discounts, tax, and shipping have produced the order payable total; it is not a discount and does not reduce the taxable base.
8. Checkout uses reservations. Preview alone never debits or reserves value.
9. Refunds restore eligible gift-card-funded amounts to the original instruments exactly once. Refund-to-store-credit goes to Wallet.
10. Expiry is disabled unless a tenant policy explicitly enables it and legal/finance approval has been recorded outside this module.

## 5. Business Requirements

### GC-BR-001 — Tenant, owner, and currency isolation

- Every card, ledger entry, reservation, redemption, policy, job, and export carries `tenant_id` from resolved context, never request input.
- User ownership is evaluated by tenant plus user; a shared user identity never combines cards across tenants.
- Instrument currency must be enabled for the tenant at issuance and match order currency at reservation and consumption.
- Repository contracts centralize tenant filters so a future global tenant scope can replace manual scoping without service/controller rewrites.

### GC-BR-002 — Secure code lifecycle

- Codes use a cryptographically secure random source and sufficient entropy; prefixes are display aids only.
- After initial secure delivery, the raw code is not stored in normal columns, logs, URLs, analytics, events, exports, exceptions, audit metadata, or notification previews.
- Lookup uses a normalized tenant-scoped keyed digest; display uses a prefix and last four characters.
- Digest uniqueness is per tenant.
- Validation/balance inquiry uses `POST`, generic responses, multi-signal throttling, and security telemetry that never records raw codes.
- Resend is authorized, throttled, audited, and relies on a controlled delivery mechanism; it cannot expose a permanently stored plaintext secret.

### GC-BR-003 — Issuance and activation

- Tenant admins may issue compensatory cards only with permission, positive amount, enabled currency, reason, actor, and idempotency key.
- Purchased cards are created in a non-spendable pending state and activate exactly once only after an authoritative paid/captured purchase event.
- Failed/cancelled purchase payments never create spendable value.
- Initial activation writes the first ledger credit; cached balance must equal that entry.
- The applicable policy is snapshotted at issue time.

### GC-BR-004 — Delivery and claim

- Delivery begins after activation and executes asynchronously after commit.
- Recipient contact is a delivery destination, not ownership proof.
- Claim is authenticated, tenant-scoped, auditable, and idempotent.
- A claimed card cannot be transferred in MVP.
- Delivery failure does not destroy active value; it enters retry/support handling.

### GC-BR-005 — Validation and checkout application

- Validation checks tenant, status, activation, expiry, available balance, ownership/possession, currency, and policy restrictions.
- Cart application stores only a safe card reference/token and requested amount; never the raw code.
- Quote preview shows the maximum currently available contribution but creates no ledger entry.
- Gift-card tender is applied after pricing, discounts, tax, and shipping. It reduces the external-payment remainder only.

### GC-BR-006 — Reservation and atomic consumption

- Order placement creates an idempotent reservation under a database transaction and row lock.
- Available balance equals current ledger projection minus active reservations.
- Multiple reservations cannot exceed available balance under concurrency.
- Confirmation consumes the reservation and creates exactly one redemption debit plus an order-redemption allocation.
- Failure/cancellation before consumption releases the reservation; stale active reservations expire through a scheduled job.
- Consumption revalidates tenant, currency, state, reservation, and amount; a stale quote cannot force redemption.

### GC-BR-007 — Mixed tender and zero-remainder orders

- Card contributions are capped at the order payable total and allocated deterministically across cards.
- Any remainder uses the selected Payment gateway.
- A fully covered order follows Payment’s documented synthetic `system_credit` settlement path so it reaches paid without recording phantom cash revenue.
- Order vendor allocation treats gift-card tender like other collected order value; GiftCard never calculates vendor commission or payout.

### GC-BR-008 — Refund, cancellation, and restoration

- Pre-consumption cancellation releases reservations.
- Post-consumption eligible refunds restore no more than the amount originally funded by each card, net of prior restorations.
- Restoration uses compensating ledger credits linked to the refund/source event; history is never edited.
- Duplicate refund events return the prior result and never double-credit.
- Refund-to-wallet is a Wallet operation and is not represented as a GiftCard.
- Cancellation/expiry of remaining value creates a ledger debit only when policy legally permits it; terminal-state races are rejected.

### GC-BR-009 — Ledger integrity and idempotency

- Ledger entries are append-only and contain tenant, card, currency, signed amount, balance before/after, type, idempotency key, source event key, actor/reference, and effective timestamp.
- Monetary values use project-standard `DECIMAL(10,2)` and bcmath strings; floats are prohibited.
- `balance_after = balance_before + signed_amount`; balances never become negative.
- Cached card balance is a projection of the ledger and can be rebuilt/reconciled.
- Financial commands use tenant-scoped idempotency/source-event uniqueness.

### GC-BR-010 — Policy and state machine

- States: `pending_payment`, `pending_activation`, `active`, `depleted`, `expired`, `cancelled`, `suspended`.
- Active reservations are separate records, not a card status.
- State transitions are explicit; late jobs cannot overwrite terminal states.
- Policies cover denominations/min/max, expiry, purchase refundability, stacking/card count, reservation TTL, and notifications.
- Policy changes affect new cards unless an explicitly legal retroactive operation exists.

### GC-BR-011 — Authorization and privacy

- Admin and tenant routes require their JWT guard plus one custom ACL permission.
- Customer endpoints require `user-api`; possession-only validation reveals only a generic usable/not-usable result and bounded balance information needed for checkout.
- Platform oversight is aggregated/masked by default; record-level access requires a separate privileged permission.
- Vendor routes and vendor ACL remain empty.
- Exports neutralize spreadsheet formulas and recheck authorization when generated and downloaded.

### GC-BR-012 — Liability, audit, and operations

- Reports separate issued, available, reserved, redeemed, restored, expired, and cancelled amounts by tenant/currency and include aging.
- Reconciliation compares cached balance, ledger balance, active reservations, and order redemptions; differences target zero.
- Security reports expose throttling/suspicion metrics without bearer secrets.
- Long-running exports/reconciliation run on named queues; scheduled expiry/reconciliation work is documented.
- Financial and privileged actions are audited with masked identifiers.

## 6. Required Data Evolution

The three current tables are insufficient and unsafe. Implementation planning must include additive/reversible migrations to:

- replace plaintext `gift_cards.code` lookup with `public_id`, `code_digest`, `code_prefix`, and `code_last_four`;
- add owner, activation/claim/terminal timestamps, policy snapshot, idempotent purchase source, and lifecycle fields;
- normalize monetary columns to project-standard `DECIMAL(10,2)` without floats;
- enrich ledger rows with signed amount, balance before/after, currency, idempotency/source keys, actor/reference, reversal link, and effective timestamp;
- add tenant/currency and ledger linkage to order redemptions;
- add `gift_card_reservations` and `gift_card_policies` tables;
- remove cascade-delete assumptions that would erase retained financial history, using the project’s tenant-offboarding strategy;
- migrate or explicitly quarantine legacy `store_credit`/`promotional` scaffold values so they cannot overlap Wallet/Promotion ownership.

## 7. API Outcomes

### Customer (`api/user/v1`)

- `POST /gift-cards/validate`
- `POST /gift-cards/claim`
- `GET /gift-cards`
- `GET /gift-cards/{publicId}`
- `POST /cart/gift-cards`
- `DELETE /cart/gift-cards/{applicationId}`

### Tenant (`api/tenant/v1`)

- list/detail issued cards using masked identifiers;
- issue compensatory card;
- suspend, resume where allowed, or cancel through auditable commands;
- read/update policies;
- request liability/reconciliation exports asynchronously.

### Platform (`api/admin/v1`)

- aggregate overview, reconciliation exceptions, and security alerts;
- no routine full-code or recipient-secret access.

## 8. Permissions

Tenant ACL: `gift-cards.show`, `gift-cards.create`, `gift-cards.cancel`, `gift-cards.suspend`, `gift-cards.adjust`, `gift-cards.export`, `gift-cards.liability-report`, `gift-card-policies.show`, `gift-card-policies.update`.

Platform ACL: `gift-cards.show`, `gift-cards.reconcile`, `gift-cards.security-monitor`, plus a distinct privileged record-view permission if later approved.

## 9. Integration Contracts

- Product marks an item as a non-inventory/non-shippable gift-card purchase product.
- Payment publishes the authoritative paid/captured source event that activates purchased value.
- Cart requests validation/application preview but cannot debit value.
- Order reserves and consumes via GiftCard’s producer-owned service contract.
- Refund requests restoration allocations to original cards; Wallet separately handles refund credit.
- Notification receives masked delivery commands after commit.
- SettlementPayout receives order revenue allocation, never codes or card ledger internals.

## 10. Delivery Plan

1. **Safety and schema foundation:** enums, states, money conventions, new migrations, legacy-data transition, tenant-scoped repositories, secure code service, immutable ledger.
2. **Issuance and administration:** policy, purchased pending/activation, compensatory issuance, claim/delivery, tenant/admin resources and ACL.
3. **Checkout reservation:** safe cart application token, available-balance validation, reservation/release/expiry, deterministic stacking.
4. **Order and payment integration:** reservation consumption, mixed tender, `system_credit` zero remainder, activation listener, idempotent events.
5. **Refund/restoration:** exact original-tender allocation, compensating entries, cancellation/suspension/expiry races.
6. **Reporting and operations:** liability, aging, reconciliation, exports, alerts, schedules/runbooks.
7. **Verification:** PHPUnit feature/unit/integration/concurrency/security coverage and documentation/Postman updates. Tests are planned but are run only with explicit user approval.

## 11. Success Measures

- Zero cross-tenant disclosure or mutation in negative isolation scenarios.
- Zero successful overdrafts or duplicate financial postings in concurrency/idempotency scenarios.
- 100% of cached balances reconcile to their ledgers and active reservations.
- 100% of refund restorations are bounded by original card-funded allocations.
- Raw codes are absent from persistent application data except a specifically approved transient delivery mechanism.
- A fully card-funded order reaches paid through `system_credit` without a gateway charge.
- Tenant liability is reproducible by currency from the ledger.

## 12. Deferred Scope

- Wallet/store credit, promotional credit, loyalty conversion;
- physical cards/POS activation;
- guest purchase/redemption until guest checkout ownership rules are specified;
- cross-currency/cross-tenant/universal cards;
- transfer, reload, cash-out, resale;
- automated jurisdiction decisions and retroactive policy changes;
- complex audience/product/category/vendor restrictions.

## 13. Remaining Product/Legal Inputs

These are tenant policy inputs rather than blockers to architecture: launch jurisdictions, allowed expiry/refund rules, denomination/min/max/daily limits, reservation TTL, maximum cards per order, and recipient-delivery retention. Defaults must be conservative (no expiry, no fees, bounded limits) until approved.
