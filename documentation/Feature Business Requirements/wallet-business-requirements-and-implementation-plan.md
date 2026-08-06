# Wallet Module (Store Credit) — Business Requirements and Implementation Plan

## 1. Feature Overview

The `Wallet` module manages tenant-funded monetary balances assigned to users in a Laravel modular-monolith, multitenant e-commerce marketplace using one shared database. It supports refund credit, goodwill credit, manual corrections, approved loyalty-to-wallet conversion, checkout holds, atomic capture/release, mixed payments, refunds, freezes, account closure, liability reporting, and ledger reconciliation.

The wallet is an internal closed-loop store-credit instrument. It is not a bank account, transferable cash balance, cryptocurrency wallet, or general-purpose payment account.

| Attribute | Value |
|---|---|
| Namespace | `Modules\Wallet` |
| Canonical folder | `Modules/Wallet` |
| Architecture | Laravel modular monolith; single shared multitenant database |
| Guards | `auth:admin-api`, `auth:tenant-api`, `auth:user-api` |
| Route files | `tenant-api.php`, `user-api.php`, `admin-api.php` |
| Priority | P2 — refunds, retention, loyalty conversion, and user balance |
| Status | Scaffolded; former `StoreCreditWallet` merged into `Modules/Wallet` in 2026-07 |
| Existing models | `WalletAccount`, `WalletLedgerEntry`, `WalletHold` |

## 2. Responsibility and Module Boundaries

The module is responsible for:

- maintaining one tenant/user/currency wallet account;
- issuing refund, goodwill, promotional, correction, and approved loyalty-conversion credits;
- recording immutable credits, debits, reversals, and restorations;
- reserving available balance during checkout;
- capturing or releasing holds safely under retries and concurrency;
- supporting wallet-only and wallet-plus-gateway checkout;
- restoring eligible wallet tender after cancellation/refund;
- freezing, unfreezing, and closing accounts under controlled workflows;
- reconciling cached balances, active holds, and ledger totals;
- reporting wallet liability, aging, holds, adjustments, and anomalies;
- publishing order payment allocations to the SettlementPayout module.

The module is not responsible for:

- external payment authorization/capture/refund;
- gift-card code generation or transferable/bearer instruments;
- loyalty-points earning or expiry;
- vendor payout execution;
- person-to-person transfers or cash withdrawal;
- foreign-exchange conversion in MVP.

### 2.1 Canonical boundary with Gift Card and Loyalty

To avoid recording the same liability in multiple ledgers:

- `Wallet` is the canonical owner of user-bound store credit, refund credit, goodwill adjustments, and loyalty-to-money conversion.
- `GiftCard` owns purchased bearer/recipient gift-card instruments and their codes.
- A claimed gift card may remain in the Gift Card ledger or be converted once into Wallet through an explicit, idempotent conversion event; it must never remain spendable in both.
- `Loyalty` owns points. If points convert to wallet value, Loyalty posts an irreversible/compensating points debit and Wallet posts a matching credit using one shared conversion reference.
- Order checkout may accept multiple tenders, but each module remains responsible for its own authorization and ledger.

## 3. Business Objectives

1. Offer fast refund-to-credit and goodwill workflows that encourage retention.
2. Maintain accurate, reproducible tenant liability by currency.
3. Prevent double spending and negative balances under concurrent checkouts.
4. Guarantee exactly-once financial effects under duplicate events and job retries.
5. Keep user balances strictly isolated across tenants and currencies.
6. Support mixed wallet and gateway payments without producing invalid zero-value gateway operations.
7. Restore and reverse funds according to the original payment allocation.
8. Protect high-risk administrative adjustments with approval and transaction authorization.
9. Detect expired/leaked holds and ledger projection differences automatically.
10. Provide sufficient evidence for audit, finance, support, and dispute investigation.

## 4. Actors and Authorization

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| User | `auth:user-api` | View own balances/history and use wallet at checkout | Own account in current tenant |
| Tenant Admin | `auth:tenant-api` | View accounts, request/approve adjustments, freeze/unfreeze/close accounts, export reports | Current tenant only |
| Platform Admin | `auth:admin-api` | Cross-tenant reconciliation oversight, aggregate risk/operations, exceptional review | All tenants with explicit permissions |
| System | Internal | Refund credit, loyalty conversion, hold lifecycle, reconciliation, notifications | Explicit tenant/user/currency context |
| Vendor Admin | None | No wallet-management access | Wallet is a tenant-funded instrument |

### 4.1 Authorization requirements

- Resolve tenant context from authenticated/trusted context before loading a wallet resource.
- Scope resource queries by `tenant_id`; wrong-tenant and inaccessible IDs return `404`.
- A user may access only the account matching `tenant_id + user_id + currency_id`.
- Tenant admins cannot adjust, freeze, close, view, or export another tenant's accounts.
- Platform aggregate access and record-level access use separate permissions.
- Queue jobs/events carry explicit tenant, wallet, currency, and source identifiers; they never infer scope from a web session.
- Tenant identifiers are included in query predicates, cache keys, distributed locks, job uniqueness keys, storage paths, metrics, and exports.
- Vendor-to-tenant assignments do not grant wallet access.

OWASP identifies cross-tenant leakage, tenant impersonation, broken isolation, and insecure direct-object access as key multitenancy risks; tenant context therefore must be enforced at every layer, not only in controllers (OWASP, “Multi Tenant Security Cheat Sheet”).

## 5. Core Business Concepts

### Wallet account

A closed-loop balance account owned by one tenant, one user, and one currency.

### Posted balance

The net result of all immutable posted ledger credits and debits. The cached `balance` is a projection; the ledger is authoritative.

### Held balance

The sum of active checkout holds. Holds do not change the posted ledger balance until capture.

### Available balance

```text
available_balance = posted_balance - active_holds_total
```

### Hold

A time-limited reservation of available funds for a cart/order/payment attempt.

### Capture

An atomic transition that posts a debit ledger entry and changes a hold from `active` to `captured`.

### Release

An atomic transition that makes held funds available again without adding a compensating ledger credit, because a hold is not itself a posted debit.

### Liability

The tenant's obligation to honor outstanding user wallet value according to program terms and applicable law/accounting policy.

## 6. Functional Business Requirements

### BR-WL-001 — Tenant, user, and currency isolation

1. Every wallet account belongs to one tenant, one user, and one currency.
2. Balances cannot transfer across tenants.
3. Balances cannot be combined or converted across currencies in MVP.
4. A user may have one wallet per supported currency within each tenant.
5. The same user may independently have wallets in multiple tenants.
6. Every ledger entry and hold must match its account's tenant and currency.

**Acceptance criteria**

- A tenant A balance is never visible or spendable in tenant B.
- A tenant A event cannot post to a tenant B account.
- A request using the correct wallet ID under the wrong tenant returns `404`.
- Currency mismatch is rejected before any hold or ledger mutation.

### BR-WL-002 — Account creation

1. Wallet accounts are created lazily on the first valid credit, balance enrollment, or checkout use.
2. Creation is idempotent under `tenant_id + user_id + currency_id`.
3. Accounts begin with zero posted and available balances.
4. Account creation does not itself create monetary value.
5. Anonymous/guest users cannot own wallets in MVP.
6. Merging user accounts requires a separately authorized migration procedure; balances must never be silently reassigned.

### BR-WL-003 — Account statuses

Recommended statuses:

```text
active
frozen
closing
closed
```

Rules:

| Operation | Active | Frozen | Closing | Closed |
|---|---:|---:|---:|---:|
| System refund credit | Yes | Yes | Policy/manual review | No; reopen/replacement workflow |
| Goodwill/manual credit | Yes | Permission/policy | No | No |
| New user debit/hold | Yes | No | No | No |
| Capture existing hold | Yes | Yes | Yes | Only if closure invariant allowed it |
| Release existing hold | Yes | Yes | Yes | Yes |
| View history | Yes | Yes | Yes | Yes, subject to retention |

1. Freezing blocks new user-initiated holds/debits but does not erase balance.
2. Existing holds must resolve by capture, release, or expiry even when frozen.
3. Closure begins with `closing`, blocks new operations, and waits for active holds and pending adjustments to resolve.
4. An account closes only when balance disposition and liability requirements are satisfied.
5. Status changes require reason, actor, timestamp, audit record, and optional evidence.

### BR-WL-004 — Monetary representation

1. Use integer minor units internally, such as cents or piastres, rather than binary floating-point values.
2. Every command carries amount and currency together.
3. Amount must be positive; direction/type determines whether it is a credit or debit.
4. Currency minor-unit and rounding rules come from the Currency/Core module.
5. Ledger and hold amounts cannot be silently rounded after authorization.
6. Maximum balance, transaction, daily credit, and daily debit limits are configurable per tenant/currency.

### BR-WL-005 — Immutable ledger

1. Every posted balance mutation creates one append-only ledger entry.
2. Entries store signed amount or an unambiguous direction/type, balance before, balance after, currency, source event, idempotency key, actor, effective time, and description/reason.
3. Posted entries cannot be edited or deleted through application workflows.
4. Corrections use reversing/compensating entries linked to the original.
5. `balance_after = balance_before + signed_amount`.
6. The cached account balance must equal the latest ledger balance and the sum of signed entries.
7. Database constraints prevent duplicate source events/idempotency keys.
8. A polymorphic `source_type/source_id` alone is insufficient when the same source can create several monetary effects; add `source_event_key`.

Recommended entry types:

```text
refund_credit
refund_reversal_debit
goodwill_credit
manual_credit
manual_debit
loyalty_conversion_credit
gift_card_conversion_credit
checkout_debit
checkout_restore_credit
chargeback_debit
correction_credit
correction_debit
migration_credit
migration_debit
expiry_debit        # only if expiry is legally/business approved
```

### BR-WL-006 — Idempotent credits

1. Refund, loyalty conversion, gift-card conversion, manual adjustment, migration, and system credits require an idempotency key and source event key.
2. Retrying the same command returns the original result and does not credit twice.
3. The idempotency scope includes tenant and operation identity.
4. Reuse of the same key with different wallet, amount, currency, or source payload is rejected and audited.
5. Event consumers verify tenant/user/currency relationships before posting.

### BR-WL-007 — Refund-to-wallet

1. Refund-to-wallet is offered only when tenant policy, payment/refund rules, and applicable law allow it.
2. User choice must be explicit where original-method refund is also available.
3. Credit occurs only after the Refund module reaches its designated approved/completed state.
4. The entry references the refund, order, original payment allocation, amount, currency, and actor/decision source.
5. A refund can create wallet credit only once per approved refund allocation.
6. Partial refunds credit only the approved amount.
7. Reversing an erroneous refund credit posts a debit; it never deletes the credit.
8. If the credited value has already been spent, the configured recovery policy applies and must not silently corrupt the balance.

### BR-WL-008 — Goodwill and manual adjustments

1. Tenant admins with `wallet.adjust.request` may request a credit/debit.
2. Required fields: user/account, currency, direction, amount, reason code, detailed note, idempotency key, and optional evidence.
3. Per-role and per-tenant thresholds determine whether secondary approval is required.
4. The requester cannot approve their own above-threshold adjustment.
5. Approval revalidates the wallet status, currency, amount, limits, and available balance.
6. A manual debit cannot create a negative balance or consume funds reserved by active holds.
7. Approved adjustments post exactly once and retain request/approval evidence.
8. Rejected/expired requests do not mutate the ledger.

High-risk, value-changing operations should use explicit transaction authorization and must be protected against bypass or altered transaction data (OWASP, “Transaction Authorization Cheat Sheet”).

### BR-WL-009 — Loyalty-to-wallet conversion

1. Conversion is enabled only by tenant policy and a defined points-to-currency rate/version.
2. The Loyalty module reserves/debits points before Wallet posts credit, using a shared conversion ID.
3. The workflow uses an orchestrated saga/outbox pattern because the two module ledgers must not diverge silently.
4. Retrying a conversion cannot post points debit or wallet credit twice.
5. Failure after one side commits triggers retry or an explicit compensating operation and reconciliation case.
6. Converted value cannot be simultaneously redeemable as loyalty points.
7. Conversion is one-way in MVP unless a separate reversal policy is explicitly implemented.

### BR-WL-010 — Gift-card-to-wallet conversion

If supported:

1. A gift card must be valid, claimed by the same user, tenant/currency compatible, and conversion-eligible.
2. Gift Card atomically removes/locks converted value and publishes a unique conversion event.
3. Wallet credits exactly once using the shared conversion reference.
4. Converted value cannot remain available in Gift Card.
5. Conversion rules must distinguish purchased value from promotional or restricted value.

This capability is optional and should be deferred unless the Gift Card module has a stable conversion contract.

### BR-WL-011 — Balance read

User/API balance response contains:

- posted balance;
- active held amount;
- available balance;
- currency;
- account status;
- recent masked/descriptive entries;
- last updated timestamp.

Rules:

- Never compute balance from client data.
- Reads must be tenant/user scoped.
- Strongly consistent balance reads are required during checkout; eventually consistent projections may be used only for non-transactional dashboards with clear timestamps.
- Admin views must not expose unrelated user data.

### BR-WL-012 — Checkout eligibility and preview

1. Wallet usage requires an authenticated user and active account.
2. Cart tenant/currency/user must match the wallet.
3. The server calculates the maximum applicable wallet amount.
4. Tenant policy may set minimum/maximum usage, excluded items, and order caps.
5. User may choose a requested amount or “use maximum available.”
6. A preview does not mutate balance or create a long-lived hold.
7. Pricing/order versions are revalidated when creating the hold.

### BR-WL-013 — Checkout calculation and tender ordering

Wallet value is payment tender, not a product discount. Calculate order pricing and tax first, then apply wallet tender:

```text
order_total = items_after_discounts
            + tax
            + shipping
            + fees

gift_card_tender = resolveGiftCardTender(order_total)

remaining_after_gift_card = order_total - gift_card_tender

wallet_tender = min(
    requested_wallet_amount,
    available_wallet_balance,
    remaining_after_gift_card,
    configured_wallet_cap
)

external_payment_due = max(
    0,
    remaining_after_gift_card - wallet_tender
)
```

Tender ordering between Gift Card and Wallet must be explicit and consistent. Recommended MVP order: restricted/expiring promotional tender, gift card, wallet, then external gateway. Tax treatment remains owned by Pricing/Tax.

### BR-WL-014 — Atomic hold creation

1. Creating a hold atomically validates active account, tenant/user/currency, cart/order version, expiry, limits, and available balance.
2. The transaction locks the wallet account and relevant active holds or uses an equivalent atomic conditional update.
3. Total active holds cannot exceed posted balance.
4. Each checkout/payment attempt has at most one active wallet hold; update/replace follows explicit idempotent rules.
5. Holds have stable idempotency/source keys.
6. Hold creation does not reduce posted `balance`; it reduces `available_balance` through the active-hold total.
7. Default hold TTL is configurable and based on checkout/payment requirements.

Laravel supports database transactions and pessimistic locking, and its cache layer supports owner-scoped atomic locks. These mechanisms can protect the critical section when combined with database constraints; locks alone are not the financial source of truth (Laravel, “Database”; Laravel, “Query Builder”; Laravel, “Cache”).

**Critical concurrency acceptance test:** with 100.00 posted balance and no holds, two simultaneous 80.00 hold requests must never create more than 100.00 total active holds. At least one request is reduced or rejected, and posted/available balances remain consistent.

### BR-WL-015 — Hold capture

1. Capture is allowed only for an active, non-expired hold attached to the intended order/payment allocation.
2. Capture occurs exactly once.
3. In one database transaction, lock the wallet/hold, revalidate identity and amount, post a checkout debit, update cached balance, and mark the hold `captured` with its ledger entry ID.
4. A frozen/closing account may capture a pre-existing valid hold according to the status matrix.
5. A closed account must not exist with unresolved active holds; closure must enforce this invariant.
6. Duplicate capture returns the original debit result.
7. Capture amount cannot exceed the held amount; partial capture is supported only if explicitly modeled.

### BR-WL-016 — Hold release and expiry

1. Release changes an active hold to `released` without posting a credit entry.
2. Expiry changes an active hold to `expired`; add `expired` to the original enum.
3. Release/expiry is idempotent.
4. Captured holds cannot be released.
5. A sweeper processes expired holds frequently and records metrics/alerts for leakage.
6. Order/payment failure events release holds immediately; TTL is a safety net.
7. A race between capture and release has exactly one winner through row locking/state predicates.

### BR-WL-017 — Mixed wallet and gateway payment

1. MVP supports wallet-first plus external payment for the remainder.
2. Do not call a gateway when the external amount is zero.
3. The wallet hold remains active while external payment authorization/capture is pending.
4. Define order-of-operations to minimize stranded states:
   - create wallet hold;
   - create/confirm external payment for remainder;
   - atomically confirm order and capture wallet hold after required payment confirmation;
   - release hold if external payment fails/expires.
5. If the gateway succeeds but wallet capture fails, open a payment-recovery workflow rather than confirming an underpaid order.
6. All tender allocations are stored on the order/payment records.

### BR-WL-018 — Wallet-only payment

1. When wallet covers the entire order, no zero-value gateway payment is created.
2. The order still receives a payment/tender record showing wallet authorization/capture.
3. Fraud, inventory, fulfillment, invoice, and notification flows remain consistent with paid gateway orders.
4. Order confirmation and wallet capture are coordinated transactionally or through a recoverable state machine/outbox.

### BR-WL-019 — Order cancellation and refunds

1. Before hold capture, cancellation releases the hold.
2. After capture, eligible cancellation/refund posts a `checkout_restore_credit`; it does not delete the debit.
3. Restore only the amount originally paid from wallet for the refunded order/items.
4. Partial refunds allocate proportionally/deterministically across original tenders and order lines.
5. Each refund allocation restores value once.
6. Gateway-paid value follows the gateway refund policy; wallet-paid value normally returns to wallet.
7. A refund-to-wallet choice for gateway-paid value creates a separate refund credit linked to the refund decision.
8. Frozen wallets may accept system refund restoration; closed-wallet restoration uses a controlled reopen/replacement/manual-review process.

### BR-WL-020 — Negative balance prevention and recovery

1. New user debits/holds must never exceed available balance.
2. Service validation is required, but database locking/constraints must also protect concurrency.
3. Manual debit cannot consume active-held value.
4. Exceptional chargeback or erroneous-credit reversal may create a recovery requirement after the user has spent the funds.
5. The MVP should not silently force the operational balance negative. Instead, freeze the wallet, create a receivable/recovery case, and offset future credits only under an approved policy.
6. Recovery actions are fully audited and must not rewrite historical ledger entries.

### BR-WL-021 — Freeze, unfreeze, and close

1. Tenant admins require explicit permissions and reason/evidence to freeze or close.
2. Platform admins may impose a compliance/risk freeze with separate permission.
3. Freeze blocks new holds and user debits immediately.
4. Unfreeze requires resolution note and authorization.
5. Closure uses a workflow, not direct status update:
   - block new activity;
   - resolve active holds/pending adjustments/refunds;
   - determine remaining balance disposition;
   - preserve ledger and reports;
   - mark closed.
6. A tenant/user soft delete must not cascade-delete financial history.

### BR-WL-022 — Marketplace vendor settlement

1. Wallet tender is a tenant liability consumed to fund an order.
2. Vendor settlement treats eligible wallet-paid order value like gateway-paid value according to normal commission/refund rules.
3. Wallet tender is allocated across order vendor lines deterministically.
4. Rounding remainders use a stable documented rule.
5. Settlement receives order allocation events/references, not direct access to user wallet mutation APIs.
6. Refunds and returns publish reversal allocations for future settlement adjustment.
7. Vendor admins cannot inspect user wallet balances or detailed wallet ledgers.

### BR-WL-023 — Notifications

Notify users for refund credit, goodwill/manual credit, debit/payment, restoration, freeze/unfreeze, closure, and material adjustment. Notify tenant/platform operators for failed captures, reconciliation differences, stale holds, large adjustments, and suspicious activity.

- Transactional wallet notices are separated from marketing consent.
- Messages include tenant, amount, currency, type/reason, masked reference, balance, and timestamp.
- Do not expose internal risk notes or unrelated order/user data.
- Notification delivery is idempotent and does not control ledger success.

### BR-WL-024 — Reconciliation

Scheduled reconciliation verifies:

```text
cached_posted_balance == SUM(signed ledger entries)

cached_active_holds == SUM(active hold amounts)

available_balance == cached_posted_balance - cached_active_holds
```

It also detects:

- duplicate source/idempotency keys;
- orphan holds or entries;
- cross-tenant/currency mismatches;
- stale active holds;
- captured holds without debit entries;
- debit entries without captured holds where a hold was required;
- negative balances or active holds above balance;
- refund/conversion events missing one side;
- order tender allocation differences.

Reconciliation must not silently rewrite financial records. It creates a case with severity, evidence, owner, status, notes, resolution, and compensating-entry references.

### BR-WL-025 — Liability and operational reporting

Tenant reporting includes:

- posted and available liability by currency;
- credit/debit volume by source/type;
- refund-to-wallet adoption;
- aging since last credit/activity;
- active, expired, captured, and released holds;
- adjustment volume by actor/reason/approval status;
- frozen/closing/closed accounts;
- stale holds and reconciliation cases;
- wallet-funded orders/refunds;
- loyalty/gift-card conversions;
- dormant balances, if legally relevant.

Wallet credits may create accounting and regulatory obligations. Finance/legal must approve recognition, breakage/expiry, customer terms, refunds, and jurisdictional classification. IFRS accounting materials are maintained through the IFRS Foundation's official standards navigator (IFRS Foundation).

### BR-WL-026 — Audit and immutability

Audit account creation, balance-affecting commands, holds/capture/release/expiry, adjustment requests/approval/rejection, refund/conversion events, freeze/unfreeze/close, reconciliation cases, exports, and privileged views.

Audit data includes tenant, actor, action, target, amount/currency where appropriate, source/reference, reason, request/correlation ID, before/after status, timestamp, and authorization outcome. Ledger entries remain append-only.

### BR-WL-027 — Limits and abuse controls

- Per-transaction, daily, monthly, account-balance, refund-credit, conversion, and adjustment limits.
- Rate limits on hold/preview and administrative endpoints.
- Detection of rapid refund-to-wallet then spend, account farming, repeated hold abandonment, adjustment concentration, and compromised-account behavior.
- Step-up authentication for high-value/sensitive admin operations.
- Risk holds/freeze and manual-review cases.
- Business rules are server authoritative and tested for sequence manipulation.

## 7. Recommended State Machines

### 7.1 Wallet account

```text
active → frozen → active
active → closing → closed
frozen → closing → closed
```

### 7.2 Wallet hold

```text
active → captured
active → released
active → expired
```

All terminal transitions are idempotent. A terminal hold never returns to active.

### 7.3 Adjustment request

```text
pending → approved → posted
pending → rejected
pending → expired
approved → failed → retry_pending → posted
```

## 8. Recommended Data Model

### 8.1 `wallet_accounts`

Recommended fields:

| Field | Purpose |
|---|---|
| `id`, `public_id` | Internal and non-sequential external identity |
| `tenant_id`, `user_id`, `currency_id` | Ownership and denomination |
| `balance_minor` | Cached posted ledger balance |
| `active_holds_minor` | Optional cached active holds projection |
| `status` | `active`, `frozen`, `closing`, `closed` |
| `status_reason_code`, `status_note` | Lifecycle evidence |
| `frozen_at`, `closed_at`, actor fields | Lifecycle audit |
| `lock_version` | Optimistic concurrency support |
| `last_activity_at` | Operations/reporting |
| timestamps | Record lifecycle |

Recommended constraints:

```text
UNIQUE (tenant_id, user_id, currency_id)
CHECK (balance_minor >= 0)
CHECK (active_holds_minor >= 0)
CHECK (active_holds_minor <= balance_minor)
```

The original `UNIQUE (tenant_id, user_id)` prevents one wallet per currency and should be changed.

Do not cascade-delete accounts or financial history when a tenant/user is deleted. Use retention-aware offboarding/anonymization procedures.

### 8.2 `wallet_ledger_entries`

Recommended fields:

- `id`, `public_id`, `tenant_id`, `wallet_account_id`, `currency_id`;
- semantic `entry_type`;
- signed `amount_minor` or explicit direction plus positive amount;
- `balance_before_minor`, `balance_after_minor`;
- `idempotency_key`, `source_event_key`;
- `source_type`, `source_id`, optional source line/allocation key;
- `reversal_of_entry_id`;
- actor morph fields;
- `description`, `reason_code`, non-sensitive `metadata`;
- `effective_at`, immutable `created_at`.

Recommended constraints:

```text
UNIQUE (tenant_id, idempotency_key)
UNIQUE (tenant_id, source_event_key)
INDEX (tenant_id, wallet_account_id, created_at)
INDEX (tenant_id, entry_type, created_at)
```

Remove normal `updated_at`/delete behavior from the append-only model.

### 8.3 `wallet_holds`

Recommended fields:

- `public_id`, `tenant_id`, `wallet_account_id`, `currency_id`;
- `amount_minor`;
- `status`: `active`, `captured`, `released`, `expired`;
- `idempotency_key`, `source_event_key`;
- cart, order, payment-attempt references;
- `captured_ledger_entry_id`;
- `expires_at`, `captured_at`, `released_at`, `expired_at`;
- `release_reason`, `metadata`, timestamps.

Recommended constraints/indexes:

```text
UNIQUE (tenant_id, idempotency_key)
UNIQUE (tenant_id, source_event_key)
INDEX (tenant_id, wallet_account_id, status)
INDEX (tenant_id, status, expires_at)
```

### 8.4 `wallet_adjustment_requests`

Add a table for request/approval separation:

- tenant/account/currency/direction/amount;
- reason, note, evidence;
- requester and approver;
- status and lifecycle timestamps;
- idempotency key;
- posted ledger entry;
- rejection/failure detail.

### 8.5 `wallet_reconciliation_cases`

Store tenant/account, case type, severity, expected/actual values, evidence, assigned actor, status, notes, compensating-entry reference, and resolution timestamps.

### 8.6 `order_wallet_payments`

Store tenant, order, account, hold, capture ledger entry, amount/currency, refunded/restored amount, and deterministic item/vendor allocation metadata.

## 9. Services and Contracts

Recommended services:

```text
WalletAccountService
WalletLedgerService
WalletCreditService
WalletAdjustmentService
WalletHoldService
WalletCheckoutService
WalletRefundService
WalletConversionService
WalletStatusService
WalletReconciliationService
WalletLiabilityService
WalletRiskService
```

Recommended contract:

```php
interface WalletServiceInterface
{
    public function getOrCreateAccount(
        int $tenantId,
        int $userId,
        int $currencyId
    ): WalletAccount;

    public function credit(CreditWalletData $data): WalletLedgerEntry;

    public function debit(DebitWalletData $data): WalletLedgerEntry;

    public function hold(CreateWalletHoldData $data): WalletHold;

    public function capture(CaptureWalletHoldData $data): WalletLedgerEntry;

    public function release(ReleaseWalletHoldData $data): WalletHold;

    public function restore(RestoreWalletPaymentData $data): WalletLedgerEntry;

    public function getBalance(WalletBalanceQuery $query): WalletBalance;
}
```

DTOs/value objects carry integer minor units and currency. Avoid `float` parameters. Controllers only validate, authorize, invoke services, and return resources.

## 10. API Requirements

### 10.1 User API

```http
GET    /api/user/v1/wallet
GET    /api/user/v1/wallet/accounts
GET    /api/user/v1/wallet/accounts/{publicId}
GET    /api/user/v1/wallet/accounts/{publicId}/ledger
POST   /api/user/v1/cart/wallet/preview
PUT    /api/user/v1/cart/wallet
DELETE /api/user/v1/cart/wallet
```

If only one tenant currency exists, `GET /wallet` may return the default account plus recent entries. Multi-currency deployments should return accounts by currency explicitly.

### 10.2 Tenant API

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
POST   /api/tenant/v1/wallet/accounts/{account}/close
GET    /api/tenant/v1/wallet/liability
GET    /api/tenant/v1/wallet/reconciliation-cases
POST   /api/tenant/v1/wallet/exports
```

Balance-changing operations use command endpoints (`POST`) and never accept a replacement balance.

### 10.3 Platform Admin API

```http
GET    /api/admin/v1/wallet/overview
GET    /api/admin/v1/wallet/reconciliation
GET    /api/admin/v1/wallet/risk-alerts
POST   /api/admin/v1/wallet/accounts/{account}/freeze
POST   /api/admin/v1/wallet/accounts/{account}/unfreeze
```

Cross-tenant endpoints return aggregate information by default; record-level access requires a separate permission and reason.

## 11. Permissions

### Tenant permissions

```text
wallet.accounts.show
wallet.ledger.show
wallet.adjust.request
wallet.adjust.approve
wallet.adjust.approve_large
wallet.accounts.freeze
wallet.accounts.unfreeze
wallet.accounts.close
wallet.liability.show
wallet.reconciliation.show
wallet.export
```

### Platform permissions

```text
wallet.show_all
wallet.reconcile_all
wallet.risk_monitor
wallet.compliance_freeze
wallet.compliance_unfreeze
```

User operations rely on authentication, current tenant, ownership, account status, and checkout policies rather than administrative ACL keys.

## 12. Events and Jobs

### 12.1 Consumed events

- `RefundApproved` or `RefundCompleted`
- `OrderConfirmed`
- `OrderCancelled`
- `PaymentFailed`
- `PaymentExpired`
- `LoyaltyConversionCommitted`
- `GiftCardConversionCommitted`
- risk/compliance freeze events

### 12.2 Published events

- `WalletCredited`
- `WalletDebited`
- `WalletHoldCreated`
- `WalletHoldCaptured`
- `WalletHoldReleased`
- `WalletHoldExpired`
- `WalletAccountFrozen`
- `WalletAccountUnfrozen`
- `WalletAccountClosed`
- `WalletReconciliationMismatchDetected`

### 12.3 Jobs

| Job | Suggested schedule | Purpose |
|---|---|---|
| `ExpireWalletHoldsJob` | Every 5–10 minutes | Expire leaked/abandoned holds |
| `ReconcileWalletAccountsJob` | Nightly | Verify ledger, cached balance, and holds |
| `ReconcileWalletConversionsJob` | Frequent/nightly | Detect one-sided module conversions |
| `GenerateWalletLiabilityReportJob` | Daily/on demand | Liability and aging projections |
| `GenerateWalletExportJob` | On demand | Authorized large export |
| `NotifyWalletTransactionJob` | Event driven | User/operator notifications |

All financial event consumers are idempotent and dependent jobs dispatch after commit.

## 13. Security, Privacy, and Compliance Requirements

- Enforce tenant context at database, application, cache, lock, queue, export, and observability layers.
- Use non-sequential public identifiers.
- Rate-limit checkout and administrative commands.
- Apply step-up authentication and maker-checker controls to large adjustments/status changes.
- Bind transaction authorization to exact account, amount, currency, direction, reason, and tenant.
- Prevent mass assignment of balance/status fields.
- Redact sensitive reason/evidence and user data from logs/notifications.
- Encrypt sensitive adjustment/reconciliation evidence according to platform policy.
- Prevent CSV/Excel formula injection.
- Audit privileged balance/history access.
- Separate financial-history retention from user-profile deletion/anonymization.
- Conduct jurisdiction-specific review before enabling wallet expiry, fees, cash equivalence, transfers, or withdrawals.
- Market the balance clearly as tenant store credit and disclose restrictions/terms.

The MVP must remain closed-loop and non-transferable. Enabling cash withdrawal, user-to-user transfer, third-party merchant use, or broad reloadability can materially change regulatory classification and requires separate legal/compliance design.

## 14. Implementation Plan

### Phase 1 — Domain and migration corrections

- Confirm Wallet as canonical store/refund-credit ledger.
- Define currency minor-unit representation and semantic ledger types.
- Change account uniqueness to `(tenant_id, user_id, currency_id)`.
- Add `expired` hold status, balance-before fields, idempotency/source keys, actor/reversal fields, and lifecycle timestamps.
- Add adjustment requests, reconciliation cases, and order-wallet allocation tables.
- Add tenant-aware constraints/indexes and non-cascading financial retention strategy.
- Implement models, enums, policies, factories, repositories, and test fixtures.

### Phase 2 — Ledger and account services

- Implement idempotent account creation.
- Implement immutable credit/debit/reversal posting.
- Add cached-balance updates under row lock.
- Implement status transitions and balance/read DTOs.
- Establish invariants and reconciliation primitives.
- Add audit/outbox events.

### Phase 3 — Refund credit and admin adjustments

- Integrate approved Refund events.
- Implement refund-to-wallet choice/evidence and duplicate protection.
- Implement adjustment request, approval, rejection, expiration, and posting.
- Add per-role thresholds, step-up authentication, and maker-checker rules.
- Add freeze/unfreeze/close workflows and notifications.

### Phase 4 — Checkout holds and wallet payment

- Add wallet preview and cart application.
- Implement atomic hold, update, release, expiry, and capture.
- Integrate wallet as tender after pricing/tax.
- Implement wallet-only and wallet-plus-gateway flows.
- Store order tender and item/vendor allocations.
- Add failure/recovery states and outbox events.

### Phase 5 — Cancellation and refund restoration

- Release pre-capture holds on failure/cancellation.
- Restore captured wallet tender through compensating credits.
- Add partial refund and multi-tender allocation.
- Support frozen/closed wallet restoration workflows.
- Publish settlement reversal allocations.

### Phase 6 — Loyalty/Gift Card conversions

- Implement shared conversion IDs and cross-module orchestration.
- Add one-sided conversion reconciliation and compensation.
- Enforce exactly-once source events.
- Enable Gift Card conversion only if its stable contract and business policy exist.

### Phase 7 — Reporting, reconciliation, and hardening

- Implement nightly ledger/hold reconciliation and case management.
- Add liability, aging, hold, adjustment, and operational reports.
- Add asynchronous exports.
- Run concurrency, idempotency, tenant-isolation, risk, and performance tests.
- Complete finance/legal review and operational runbooks.

## 15. Testing Requirements

### 15.1 Unit tests

- Minor-unit amount validation.
- Posted/held/available balance calculations.
- Ledger balance invariants.
- Account and hold state machines.
- Idempotency payload matching.
- Adjustment approval thresholds.
- Multi-tender and refund allocation/rounding.
- Freeze/close eligibility.

### 15.2 Feature tests

- Every guard and permission combination.
- Wrong tenant/user/account returns `404`.
- Multi-currency account uniqueness.
- Refund credit and manual adjustment workflows.
- User ledger/balance views.
- Freeze/unfreeze/close behavior.
- Export authorization at request and download.

### 15.3 Integration tests

- Refund-to-wallet event.
- Checkout with wallet only.
- Wallet plus gateway payment.
- Gift card plus wallet plus gateway ordering.
- Order confirmation/cancellation/payment failure.
- Partial return/refund restoration.
- Loyalty/Gift Card conversion saga.
- Settlement allocation and reversal.
- Notifications and reconciliation cases.

### 15.4 Concurrency tests

- Two holds compete for one balance.
- Hold capture races with release/expiry.
- Manual debit races with checkout hold.
- Refund credit event is delivered twice.
- Two workers create the same account.
- Account freeze/closure races with hold creation/capture.
- Reconciliation runs while ledger posting occurs.

### 15.5 Security and abuse tests

- Cross-tenant direct-object references.
- Cache/lock/job-key tenant collision.
- Adjustment authorization bypass or requester self-approval.
- Replay with same idempotency key and altered amount.
- Refund-to-wallet then rapid-spend abuse.
- Mass assignment of balance/status.
- Sensitive-data leakage and spreadsheet formula injection.

### 15.6 Critical marketplace scenario

Given one user belongs to tenant A and tenant B, and a tenant A order contains items from multiple vendors:

- wallet accounts and balances remain independent per tenant/currency;
- only tenant A balance can fund the order;
- one atomic hold covers the authorized tenant A amount;
- wallet and gateway allocations equal the order total;
- capture posts exactly one debit;
- vendor settlement receives wallet-funded line allocations like gateway tender;
- partial refund restores only the wallet-funded refundable share and reverses the corresponding settlement allocation;
- retries cannot duplicate any financial effect.

## 16. MVP Scope

### Include

- One wallet per tenant/user/currency.
- Refund, goodwill, and controlled manual credits/debits.
- Immutable ledger with cached posted balance.
- Atomic holds with capture, release, expiry, and TTL sweeper.
- Wallet-only checkout.
- Wallet-first plus gateway split payment.
- Cancellation and partial/full refund restoration.
- Freeze/unfreeze/controlled close.
- User balance and ledger endpoints.
- Tenant adjustment workflow with maker-checker controls.
- Order/vendor tender allocation for settlement.
- Nightly reconciliation, liability reporting, notifications, audit, and exports.

### Defer

- User-to-user transfers.
- Cross-tenant balances or coalition wallet.
- Cross-currency conversion.
- Cash withdrawal/redemption.
- External top-up/reload unless separately approved.
- Third-party merchant spending.
- Credit/overdraft or general negative balance.
- Fees, dormancy charges, or expiration without legal/finance approval.
- Gift-card conversion until Gift Card contract is stable.
- Complex loyalty conversion reversals.

## 17. KPIs and Operational Metrics

- Outstanding posted and available liability by tenant/currency.
- Refund-to-wallet adoption rate.
- Wallet-funded gross merchandise value and order share.
- Wallet repeat-purchase/conversion impact.
- Hold creation, capture, release, expiry, and leakage rates.
- p95 hold/capture latency.
- Adjustment volume/value by actor/reason.
- Frozen/closing/negative-recovery cases.
- Reconciliation mismatch volume and resolution time.
- Duplicate financial effects, target zero.
- Concurrent overspend incidents, target zero.
- Conversion saga failures and one-sided postings.

## 18. Risks and Controls

| Risk | Primary controls |
|---|---|
| Cross-tenant leakage | Trusted tenant context, scoped queries/policies/caches/locks, negative tests |
| Concurrent overspend | Row locks/atomic predicates, holds, constraints, deterministic state machine |
| Duplicate credits/debits | Tenant-scoped idempotency and source-event uniqueness |
| Hold leakage | Immediate event release plus TTL sweeper and alerts |
| Ledger/cache drift | Transactional projection update and nightly reconciliation cases |
| Admin abuse | Limits, step-up authentication, maker-checker, evidence, audit |
| Refund/credit loops | Original tender allocation, source linkage, exactly-once restoration |
| Cross-module double value | Canonical ownership and shared conversion saga/reference |
| Underpaid mixed order | Recoverable payment state machine and allocation invariants |
| Regulatory expansion | Closed-loop, non-transferable MVP and legal review before expansion |

## 19. Open Business Decisions

1. Which jurisdictions and currencies are supported at launch?
2. Is refund-to-wallet optional or allowed only after explicit user choice?
3. Can frozen wallets receive all credits or only system refund/restoration credits?
4. What transaction, daily, and maximum-balance limits apply?
5. What adjustment thresholds require secondary approval/step-up authentication?
6. What is the checkout hold TTL, and can partial capture occur?
7. Is wallet tender applied before or after Gift Card tender?
8. How are mixed-tender refunds allocated: original-tender-first or proportional?
9. What happens when an erroneous credited amount has already been spent?
10. Is loyalty-to-wallet conversion included in MVP or later?
11. Can wallet value expire? The recommended default is no until legal/finance review.
12. What customer terms, liability recognition, and dormant-balance policies apply?

## 20. Definition of Done

The Wallet feature is complete when:

- Wallet is documented as the canonical user-bound store/refund-credit ledger.
- Every account/entry/hold/query/job/cache/export is tenant- and currency-scoped.
- Account uniqueness supports `(tenant, user, currency)`.
- Money uses integer minor units and never floats.
- Ledger entries are immutable and every cached balance is reproducible.
- Active holds—not provisional ledger debits—reduce available balance.
- Concurrent requests cannot over-hold or over-debit an account.
- Hold capture/release/expiry is atomic, idempotent, and race-safe.
- Refund/manual/conversion retries cannot duplicate value.
- Wallet-only and wallet-plus-gateway checkout work without zero-value gateway calls.
- Cancellation/refund restoration is linked, proportional, and exactly once.
- Frozen/closing/closed status behavior is enforced, including existing-hold resolution.
- Multi-vendor wallet tender and refund allocations reach SettlementPayout correctly.
- Reconciliation detects ledger, balance, hold, order, and conversion mismatches without silently rewriting history.
- Administrative adjustments use limits, approval, transaction authorization, and audit evidence.
- Authorization, concurrency, idempotency, recovery, abuse, and cross-tenant tests pass.
- Finance/legal decisions and operational runbooks are documented.

## Works Cited

IFRS Foundation. “IFRS Accounting Standards Navigator.” *IFRS Foundation*, [https://www.ifrs.org/issued-standards/list-of-standards/](https://www.ifrs.org/issued-standards/list-of-standards/).

Laravel. “Cache: Atomic Locks.” *Laravel 12.x Documentation*, [https://laravel.com/docs/12.x/cache#atomic-locks](https://laravel.com/docs/12.x/cache#atomic-locks).

Laravel. “Database: Database Transactions.” *Laravel 12.x Documentation*, [https://laravel.com/docs/12.x/database#database-transactions](https://laravel.com/docs/12.x/database#database-transactions).

Laravel. “Query Builder: Pessimistic Locking.” *Laravel 12.x Documentation*, [https://laravel.com/docs/12.x/queries#pessimistic-locking](https://laravel.com/docs/12.x/queries#pessimistic-locking).

OWASP Foundation. “Business Logic Security Cheat Sheet.” *OWASP Cheat Sheet Series*, [https://cheatsheetseries.owasp.org/cheatsheets/Business_Logic_Security_Cheat_Sheet.html](https://cheatsheetseries.owasp.org/cheatsheets/Business_Logic_Security_Cheat_Sheet.html).

OWASP Foundation. “Multi Tenant Security Cheat Sheet.” *OWASP Cheat Sheet Series*, [https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html).

OWASP Foundation. “Transaction Authorization Cheat Sheet.” *OWASP Cheat Sheet Series*, [https://cheatsheetseries.owasp.org/cheatsheets/Transaction_Authorization_Cheat_Sheet.html](https://cheatsheetseries.owasp.org/cheatsheets/Transaction_Authorization_Cheat_Sheet.html).
