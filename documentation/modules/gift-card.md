# GiftCard Module

> **2026-11-18 physical obligation retention:** active attached reservations and their card liability survive expiry/release when retained partial physical handoff exists. Card expiry prelocks sorted purchases before instrument locks. Keyset sweeps skip protected rows without starving other due cards/holds. Cancellation with any active checkout authorization or a negative adjustment that would consume reserved backing returns 409 under the card lock, leaving held value intact. Retention does not authorize expired capture. See [physical tender retention](../planning/28-physical-tender-retention.md).

> **Status:** Implemented on feature `059-gift-card`; pending approved test execution and production migration review. Secure routes must remain disabled until legacy quarantine and reconciliation are complete.

**Namespace:** `Modules\GiftCard`<br>
**Spec type:** IMPLEMENT<br>
**Guards:** `admin-api`, `tenant-api`, `user-api`; no vendor surface<br>
**Priority:** P2 / Finance and retention, after Product, Cart, Order, Payment, Currency, and Refund contracts are stable

## Responsibility

GiftCard owns tenant-funded digital gift-card instruments: secure issuance, purchase activation, recipient claim/delivery, per-card ledger, checkout reservations/redemption, restoration to original cards, expiry/cancellation, and liability reconciliation.

`Modules/Wallet` is the canonical owner of user store credit, refund credit, goodwill adjustments, loyalty conversion, wallet holds, and wallet ledger. GiftCard must not create a second user wallet under a `store_credit` type.

## Implemented architecture

| Area | Current state | Required disposition |
|---|---|---|
| Models/filters | Secure card, transaction, reservation, redemption, policy, and cart-application models | Secret filters removed; resources expose masked identifiers only |
| Schema | Additive secure identity/lifecycle, immutable ledger, reservation, policy, redemption, and cart-application migrations | Legacy columns retained temporarily for reversible rollout |
| API | Explicit User, Tenant, and Admin JSON endpoints | Service interfaces and API resources enforce layering |
| Layering | Controllers → service contracts → tenant repositories → models | Cross-module consumers use GiftCard-owned contracts |
| Authorization | Admin/Tenant ACL catalogs and guarded routes | Vendor route remains empty |
| Vendor | Empty route file | Keep empty; vendor admins have no direct GiftCard access |
| Tests | Feature/unit suites registered in `phpunit.xml` | Execution requires repository-owner approval |

## Operations

- `ExpireGiftCardReservationsJob` runs every five minutes on `maintenance`.
- `ExpireGiftCardsJob` runs hourly on `maintenance`: it releases active holds,
  writes off remaining value with an `EXPIRY_DEBIT`, and moves the card to
  `expired`. Only cards issued under a policy with `expiry_days` carry an
  `expires_at`, so tenants without an approved expiry rule are never touched.
- Tenant reconciliation dispatches daily at 02:30 on `maintenance`. It compares
  cached balance, ledger balance, active reservations, and order redemption
  allocations, and reports the specific differences found.
- Delivery uses `critical`; exports use `exports`.
- Delivery failures retain active value and retry with exponential delays. A
  missing one-time delivery proof requires controlled support reissue; never log
  or place the original code in a ticket.
- Export files live on the private local disk under a tenant/export identifier,
  contain masked fields only, and neutralize spreadsheet formulas.
- Legacy rollout: dry-run and execute `gift-card:migrate-legacy`, resolve
  quarantined Wallet/Promotion-owned rows, reconcile, then separately approve
  plaintext-column removal.
- Recovery: stop GiftCard workers/routes, restore the pre-migration backup or run
  additive migration rollback, and preserve ledger/export evidence according to
  finance retention policy.

## Domain boundary

### Owned here

- purchased and tenant-issued compensatory digital gift cards;
- code digest/masking/claim/delivery;
- instrument balance ledger and reservations;
- checkout redemption and original-card restoration;
- gift-card policy snapshots and financial liability.

### Owned elsewhere

- Wallet: store credit/refund credit/goodwill/user balance;
- Pricing: discounts and tax calculation;
- Cart: cart state and application references;
- Order: order state and tender allocation;
- Payment: external capture and zero-remainder `system_credit` settlement;
- Refund: refund approval and allocation request;
- SettlementPayout: vendor settlement.

## Core invariants

1. `tenant_id` is resolved context, never request data; wrong tenant returns 404.
2. Code lookup is tenant-scoped keyed digest; raw codes do not appear in URLs, logs, exports, or routine storage.
3. One card has one enabled currency and cannot convert in MVP.
4. Money uses `DECIMAL(10,2)` and bcmath strings, never float.
5. Enum fields use integer-backed PHP enums stored as `TINYINT`, starting at 1;
   boolean flags use `TINYINT` values 0/1.
6. Ledger rows are append-only and idempotent; corrections are compensating entries.
7. Available balance is cached ledger balance less active reservations.
8. Reservation/consume/release/restore operations use transactions and row locks; balance never becomes negative.
9. Gift-card value is tender after discount/tax/shipping calculation, not a taxable discount.
10. Fully covered orders use Payment’s synthetic `system_credit` paid path.
11. Vendor admins never access cards/codes/ledger; vendors are paid from order allocation.

## Target entities

| Entity | Purpose |
|---|---|
| `GiftCard` | Tenant/currency-scoped instrument, masked identity, ownership, lifecycle, policy snapshot, cached balance |
| `GiftCardTransaction` | Immutable signed monetary movement with balance before/after, idempotency/source/actor/reference |
| `GiftCardReservation` | Atomic checkout hold with cart/order reference, TTL, and consume/release lifecycle |
| `OrderGiftCardRedemption` | Tenant/currency/order/card/ledger allocation and restored amount |
| `GiftCardPolicy` | Per-tenant issuance, denomination, expiry, stacking, refundability, TTL, and notification settings |

Target statuses: `pending_payment`, `pending_activation`, `active`, `depleted`, `expired`, `cancelled`, `suspended`. Reservation state is not a card status.

## Key workflows

### Purchased card

Gift-card Product → Cart/Order → external Payment paid/captured → idempotent activation credit → after-commit delivery → recipient claim.

### Checkout

Validate/preview → safe cart application reference → atomic reservation at order placement → consume after confirmation or release on failure/timeout → Payment charges only the remaining amount.

Multi-vendor checkout: Invoice's `CheckoutService` splits the cart's gift-card capacity across the N vendor orders by payable share and calls the existing per-order `reserve()` once per order with the cards' *remaining* requested amounts — so each order carries its own reservations (`gift_card_reservations.order_id`), and `consumeOrder` / `releaseOrder` / `restoreRefund` keep working per order unchanged. No producer-side change was needed for this.

### Refund

Refund determines original-tender allocation → GiftCard restores the eligible card-funded share exactly once with compensating credits. Refund-to-store-credit is sent to Wallet.

## Planned API

Customer routes under `api/user/v1`: validate by POST, claim, list/detail owned cards, apply/remove a safe cart reference.

Tenant routes under `api/tenant/v1`: list/detail masked cards, issue compensatory cards, suspend/cancel/adjust through auditable commands, manage policies, request liability/reconciliation exports.

Platform routes under `api/admin/v1`: aggregate overview, reconciliation exceptions, security alerts. Record-level access requires a distinct privileged permission.

No raw code appears as a route parameter or query string.

## ACL catalog

Tenant: `gift-cards.show`, `gift-cards.create`, `gift-cards.cancel`, `gift-cards.suspend`, `gift-cards.adjust`, `gift-cards.export`, `gift-cards.liability-report`, `gift-card-policies.show`, `gift-card-policies.update`.

Platform: `gift-cards.show`, `gift-cards.reconcile`, `gift-cards.security-monitor`.

## Dependencies

**Requires:** Tenant, User, Currency, Product, Cart, Order, Payment, Refund, Notification.<br>
**Integrates with:** Reports, AuditLog, SettlementPayout.<br>
**Explicitly separate:** Wallet, Loyalty, Promotion.

## Delivery reference

The authoritative requirements, design, contracts, migration map, and atomic task order live in `specs/059-gift-card/`. The old assumption that existing migrations are sufficient is rejected: secure codes, reservations, idempotency, and reconcilable liability require schema evolution.

## Tenancy Ownership (Feature 077)

Cards, policies, reservations, transactions, applications, and redemptions are immutable `T-FIN`; redemption ownership is backfilled from the order before NOT NULL enforcement.
