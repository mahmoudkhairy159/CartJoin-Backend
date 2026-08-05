# Loyalty Module — Business Requirements and Implementation Plan

## 1. Feature Overview

The `Loyalty` module manages tenant-funded customer loyalty programs in a Laravel modular-monolith, multitenant e-commerce marketplace using one shared database. It supports points earning, checkout redemption, reversals, expiry, optional membership tiers, referrals, birthdays, reviews, manual adjustments, financial-liability reporting, and abuse controls.

Every account, rule, points lot, ledger entry, redemption, tier membership, job, export, and API operation must be scoped to a tenant. A user's activity or balance in one tenant must never affect another tenant.

| Attribute | Value |
|---|---|
| Namespace | `Modules\Loyalty` |
| Architecture | Laravel modular monolith; single shared multitenant database |
| Guards | `auth:admin-api`, `auth:tenant-api`, `auth:user-api` |
| Route files | `admin-api.php`, `tenant-api.php`, `user-api.php` |
| Priority | P2 — after Order, Payment, Refund, and core pricing are stable |
| Status | Implemented and hardened through Spec Kit feature `060-loyalty` (2026-08-05 review) |

### 1.1 Implemented baseline

The implementation includes immutable rule versions and ledger entries,
integer-minor-unit monetary allocations, FIFO lots, atomic cart reservations,
cart-to-order reservation attachment, deterministic order-item/vendor
allocations, delivery-time earning, exact partial-refund compensation,
maker-checker adjustments with password step-up, tenant-scoped reporting,
queued exports, durable notification deduplication, reconciliation alerts, and
Admin/Tenant/User APIs. Vendor Loyalty administration remains intentionally out
of MVP scope.

Program retirement is a separate audited wind-down transition. The tenant must
persist one positive-integer disposition: redeem through a published deadline,
expire under published terms, or migrate to a tenant-scoped replacement
program. Final deactivation is rejected while the deadline is still open or a
selected migration has not been recorded as complete.

All persisted closed sets use positive integer-backed PHP enums stored in
unsigned `TINYINT` columns, beginning at value `1`. All persisted Boolean flags
use unsigned `TINYINT` values restricted to `0|1`; native database ENUM and
Boolean columns are prohibited.

## 2. Responsibility and Boundaries

The module is responsible for:

- configuring tenant loyalty programs and versioned earn/redemption policies;
- maintaining one loyalty account per tenant, user, and program;
- awarding points for eligible, completed business events;
- maintaining an append-only points ledger and expiring points lots;
- reserving and redeeming points atomically at checkout;
- reversing earned or redeemed points after cancellations, returns, and refunds;
- evaluating tier qualification and benefits;
- processing referral, birthday, review, and manual bonuses;
- notifying users about earnings, redemptions, tier changes, and expiry;
- reporting outstanding points liability, engagement, redemption, expiry, and adjustments;
- protecting the program against duplicate events, concurrency errors, and abuse.

The module is not responsible for:

- calculating base product prices, coupons, tax, or shipping;
- deciding whether an order is delivered or a review is publishable;
- issuing external payment refunds;
- implementing referral identity verification outside the Referral/User domains;
- implementing vendor settlements, although it publishes allocation data needed by settlement accounting.

## 3. Business Objectives

1. Increase repeat purchase rate, customer lifetime value, and engagement.
2. Give each tenant independent program rules, balances, tiers, and reporting.
3. Ensure every balance can be reproduced from immutable points transactions.
4. Prevent negative balances and duplicate earning or redemption.
5. Award purchase points only after the order or item becomes economically eligible, normally after delivery.
6. Prevent earn-redeem loops by excluding loyalty-funded value from qualifying spend.
7. Apply refunds and cancellations proportionally and audibly.
8. Track expiry using points lots so the earliest-expiring points are consumed first.
9. Provide accounting data for outstanding points and expected redemption liability.
10. Protect personal data and minimize collection for birthday and referral rewards.

## 4. Actors and Authorization

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `auth:admin-api` | Cross-tenant operational monitoring, aggregate reporting, compliance support | All tenants with explicit permissions |
| Tenant Admin | `auth:tenant-api` | Configure program/rules/tiers, inspect accounts, make controlled adjustments, export reports | Current tenant only |
| User | `auth:user-api` | View own account/history/tier, preview and apply points at checkout | Own account in current tenant |
| System | Internal | Process eligible domain events, expiry, tier evaluation, notifications, reconciliation | Explicit tenant context |
| Vendor Admin | None in MVP | No loyalty administration access | Vendor-funded boosts deferred |

### 4.1 Authorization requirements

- Resolve the current tenant before loading loyalty resources.
- Scope all queries by `tenant_id`; inaccessible resources return `404`.
- A user may access only the account matching `tenant_id + user_id + program_id`.
- Tenant admins cannot access other tenants' programs, accounts, adjustments, or exports.
- Queue jobs and event consumers carry an explicit `tenant_id` and never infer it from an authenticated session.
- Platform endpoints use separate permissions for aggregates and record-level access.
- Policies, repositories, application services, exports, jobs, events, notifications, and caches independently preserve tenant scope.

OWASP recommends deriving tenant context from authenticated, trusted sources, including tenant identifiers in queries and cache keys, and preventing user-controlled tenant switching (OWASP, “Multi Tenant Security Cheat Sheet”).

## 5. Core Concepts

### Loyalty program

A tenant-owned configuration defining earning, redemption, expiry, tier, bonus, and exclusion policies. The MVP should support one active default program per tenant while keeping the schema capable of supporting multiple programs later.

### Loyalty account

A user's points account within one tenant and one loyalty program.

### Points transaction

An immutable signed ledger entry representing an earn, redeem, reversal, expiration, or manual adjustment.

### Points lot

An expirable portion of earned points with its own original amount, remaining amount, earned date, and expiry date. Lots make expiry and FIFO consumption deterministic.

### Redemption reservation

A temporary hold placed on points during checkout to prevent two carts or requests from spending the same balance.

### Qualifying spend

The eligible monetary amount used to calculate purchase points after exclusions, discounts, returns, tax, shipping, gift cards, and loyalty tender are handled according to tenant policy.

## 6. Functional Business Requirements

### BR-LY-001 — Tenant and program isolation

1. Every program, rule, tier, account, lot, transaction, reservation, and tier history record belongs to one tenant.
2. A user has a separate loyalty account per tenant and program.
3. Points cannot be transferred, pooled, earned, or redeemed across tenants.
4. Program currency and tenant commerce currency must be compatible.
5. Vendor relationships must not expand loyalty access.

**Acceptance criteria**

- A user with 1,000 points in tenant A sees no part of that balance in tenant B.
- A tenant A administrator receives `404` for tenant B account IDs.
- Events with mismatched tenant, order, and account relationships are rejected and audited.

### BR-LY-002 — Program configuration and versioning

The tenant can configure:

- program name, code, description, activation dates, and status;
- base earning ratio;
- redemption conversion ratio;
- minimum redemption points and redemption increments;
- maximum redemption percentage or amount;
- points expiry policy;
- qualifying order/item statuses;
- eligible/excluded products, categories, brands, vendors, fees, tax, and shipping;
- whether coupon- and gift-card-funded portions earn points;
- first-order, referral, birthday, and published-review bonuses;
- stacking rules;
- tier qualification metric and evaluation period;
- cancellation/refund clawback policy;
- negative-balance handling;
- notification and expiry-reminder settings.

Rules used for a financial/points event must be snapshotted or version-referenced. Updating a program must not recalculate historical transactions unless a separately authorized migration is executed.

### BR-LY-003 — Program activation and deactivation

1. Only one default program may be active per tenant in MVP.
2. Deactivation stops new earning and redemption but does not delete accounts or history.
3. Tenant admins must select how outstanding points are handled: remain redeemable during a wind-down period, expire under published terms, or migrate to a replacement program.
4. Material rule changes require effective dates and user communication where applicable.
5. Programs with financial history cannot be hard-deleted.

### BR-LY-004 — Loyalty account creation

1. Create accounts lazily on first eligible event or explicit enrollment.
2. Creation is idempotent under `tenant_id + user_id + loyalty_program_id`.
3. Guest orders do not earn points unless later claimed through a verified account-linking process.
4. Suspended/closed accounts cannot earn or redeem, but their history remains available according to retention policy.
5. Cached balances must reconcile to the immutable ledger and unexpired lots.

### BR-LY-005 — Purchase earning eligibility

1. Purchase points accrue after `OrderDelivered` or eligible item fulfillment, not merely order placement or payment authorization.
2. Multi-vendor orders may earn incrementally per delivered item/fulfillment to support partial delivery and return.
3. Each order item or allocation produces at most one earning event per program version.
4. Non-qualifying components are excluded according to policy.
5. Points redeemed on the order do not themselves earn points.
6. Gift-card tender is normally payment and may still earn points unless tenant policy excludes it; the chosen rule must be explicit.
7. Cancelled, failed, fraudulent, fully refunded, or non-delivered value does not earn points.

Recommended calculation:

```text
qualifying_spend_minor = eligible_items_after_discounts_minor
                       - loyalty_funded_portion_minor
                       - excluded_components_minor

base_points = floor(
    qualifying_spend_minor
    × points_per_currency_minor_unit
)

earned_points = floor(base_points × tier_multiplier × campaign_multiplier)
```

Define multiplier stacking and rounding order explicitly. Persist the inputs and rule version so every award is reproducible.

### BR-LY-006 — Special earning events

#### First order

- Award once per `tenant_id + user_id + program_id` after the first qualifying order is delivered.
- Cancelled or returned first orders do not permanently consume eligibility unless policy says otherwise.

#### Published review

- Award only after the Review module publishes an eligible, verified-purchase review.
- Award once per eligible review/order item.
- Revoke when the review is removed for fraud or policy violation, not merely edited.

#### Referral

- Award after the referred user's qualifying milestone, normally first delivered order, rather than signup alone.
- Prevent self-referral, circular referral, reused identity/payment/device abuse, and duplicate awards.
- Store only necessary risk signals subject to privacy policy.

#### Birthday

- Award once per program year and only to eligible active accounts.
- Avoid requiring a full birth date when month/day or an eligibility flag is sufficient.
- Define leap-day behavior and tenant timezone.
- Prevent repeated profile date changes from producing awards.

#### Manual grant

- Require permission, reason code, note, actor, and idempotency key.
- Enforce per-actor thresholds; large adjustments require secondary approval.

The data-minimization principle calls for personal data to be adequate, relevant, and limited to the stated purpose, which is especially relevant when using birth dates and referral-risk data (Information Commissioner's Office).

### BR-LY-007 — Append-only points ledger

1. Every transaction stores a signed point amount: credits positive and debits negative.
2. Store balance before, balance after, type, source event key, idempotency key, actor, reference, rule version, effective time, and metadata.
3. Posted transactions are immutable.
4. Corrections use reversal or compensating entries linked to the original.
5. Database constraints prevent repeated processing of the same event.
6. The account balance equals posted credits and debits, excluding active reservations.
7. Lifetime earned points increase only for defined qualifying credits and are not a substitute for a tier qualification metric.

Recommended transaction types:

```text
purchase_earn
first_order_bonus
referral_bonus
birthday_bonus
review_bonus
campaign_bonus
manual_credit
manual_debit
redemption_debit
redemption_restore
earn_reversal
expiry_debit
tier_adjustment
migration_credit
migration_debit
```

### BR-LY-008 — Points lots and expiry

1. Every expirable credit creates a points lot with its own expiry timestamp.
2. Non-expiring points use `expires_at = null`.
3. Redemption consumes available lots by earliest expiry first, then oldest creation time.
4. Expiry debits only the lot's remaining points.
5. Expiration jobs are idempotent and transactionally update lots, ledger, and account balance.
6. Active reservations protect their allocated lots until consumed or released.
7. Points restored after refund use an explicit expiry policy: original expiry, minimum grace period, or new expiry.
8. Users receive configurable reminders, such as 30, 14, and 7 days before expiry, without duplicate notifications.
9. Changes to expiry policy apply prospectively unless published terms or law require otherwise.

A single `expires_at` on `loyalty_transactions` without remaining-lot tracking is insufficient because partial redemption cannot identify which earned points remain available.

### BR-LY-009 — Redemption preview and eligibility

1. Users may preview redemption without changing balance.
2. Validate program/account status, minimum points, increments, balance, cart ownership, tenant, currency, product exclusions, and percentage cap.
3. The preview includes points requested, points applicable, monetary value, cap reason, expiration impact, and remaining payable amount.
4. Server-side pricing is authoritative; client-calculated values are never trusted.
5. A policy/version identifier is attached to the preview and revalidated during checkout.

### BR-LY-010 — Checkout calculation order

Loyalty redemption is a tenant-funded price adjustment/reward, not external payment tender. The tax treatment may vary by jurisdiction and must be handled by the Pricing/Tax policy rather than hard-coded in Loyalty.

Recommended generic flow:

```text
items_subtotal
- item and flash-sale discounts
- coupon discount
= discounted_items_subtotal

loyalty_discount = min(
    redeemable_points × currency_value_per_point,
    configured_redemption_cap,
    eligible_amount
)

taxable_base = TaxService.resolveBase(
    discounted_items_subtotal,
    loyalty_discount,
    jurisdiction_policy
)

order_total = taxable_base + tax + shipping + fees
gift_card_tender = min(gift_card_available, order_total)
external_payment_due = max(0, order_total - gift_card_tender)
```

The Pricing/Tax service owns final ordering and rounding. Loyalty returns an authorized adjustment and allocation, not a replacement grand total.

### BR-LY-011 — Atomic reservation and redemption

1. Applying points to a cart creates or updates a short-lived reservation; it does not immediately post a permanent redemption debit.
2. Available points equal posted balance minus active reservations.
3. Reservation is atomic and cannot exceed available points.
4. On order confirmation, consume the reservation and post one idempotent redemption debit.
5. On failure, timeout, cart removal, or pre-confirmation cancellation, release the reservation.
6. Lock account and lot rows in deterministic order.
7. Use database constraints and conditional updates as the financial source of truth.
8. Multiple concurrent carts cannot reserve the same points twice.

Laravel provides database transactions, pessimistic locking, and atomic locking facilities that can protect the redemption critical section when combined with database uniqueness constraints (Laravel, “Database”; Laravel, “Cache”).

**Critical acceptance test:** with 1,000 available points, two simultaneous attempts to reserve 800 each must never result in more than 1,000 total reserved/redeemed points, and the ledger must remain consistent.

### BR-LY-012 — Cancellation, return, and refund clawback

1. Pre-confirmation cancellation releases reserved points.
2. Cancelling/refunding an order restores redeemed points proportionally through compensating transactions.
3. Earned purchase points are reversed proportionally to returned/refunded qualifying spend.
4. Reversal references the original earning transaction and refund/order item.
5. Duplicate refund events cannot reverse or restore twice.
6. If earned points were already spent, apply the configured policy:
   - allow a bounded negative balance and block further redemption;
   - offset future earnings until zero;
   - cap reversal at current available balance and open a review case.
7. The MVP recommendation is a bounded negative balance with future earnings offset and redemption blocked, because silently skipping clawback enables abuse.
8. Refund allocation and rounding must be deterministic at order-item level.

### BR-LY-013 — Tier qualification

1. Tiers have stable internal codes, localized display names, thresholds, evaluation metric, multiplier, benefits, and effective dates.
2. Thresholds cannot overlap and must increase monotonically.
3. Qualifying metric should be configurable as rolling qualifying points or spend; it should not automatically equal redeemable balance.
4. Redeeming points does not downgrade a user when qualification is based on earned activity.
5. Tier evaluation runs after eligible earn/reversal events and through a scheduled reconciliation job.
6. Tier upgrades and downgrades record effective dates, prior/new tier, reason, and evaluation snapshot.
7. Downgrade may use a grace period.
8. Benefits are capability codes/configuration, not unvalidated arbitrary JSON behavior.

**MVP recommendation:** implement tier labels, thresholds, and earn multipliers; defer complex benefits such as free shipping, priority support, or exclusive pricing until their owning modules expose stable contracts.

### BR-LY-014 — Program, tier, and rule changes

1. Changes have effective timestamps and audit history.
2. Existing points retain the terms captured at earning where required.
3. Lowering redemption value, shortening expiry, or removing benefits may require notice and legal review.
4. Tier deletion is blocked when historical/current memberships reference it; deactivate it instead.
5. Recalculation jobs must use explicit migration/version rules rather than silently rewriting history.

### BR-LY-015 — Manual adjustments

1. Tenant admins with `loyalty.accounts.adjust` can credit or debit points.
2. Require account, signed points or direction, reason code, explanation, actor, expiry rule for credits, and idempotency key.
3. Debits cannot exceed policy limits without secondary approval.
4. Adjustment cannot make balance more negative than configured floor.
5. Admins cannot approve their own above-threshold adjustment.
6. No transaction may be edited or deleted after posting.

### BR-LY-016 — Marketplace funding and settlement

1. In MVP, the tenant funds the loyalty program.
2. Multi-vendor orders earn against full eligible tenant-level spend, subject to exclusions.
3. Redemption value is allocated across eligible order items/vendors proportionally and with deterministic rounding.
4. Vendor settlement must receive the tenant-funded discount allocation so vendor payable amounts follow marketplace policy.
5. Refunds reverse the original allocation.
6. Vendor admins have no program-management access in MVP.
7. Vendor-funded multipliers/campaigns require a later funding and settlement contract.

### BR-LY-017 — Notifications

Notify users when points are earned, redeemed, restored, reversed, nearing expiry, expired, manually adjusted, or when tier status changes.

- Notification deduplication uses the source event and template type.
- Messages show the points change, new balance, reason, tenant/program name, and relevant expiry—not sensitive risk metadata.
- Marketing communications require the appropriate consent; transactional ledger notifications are categorized separately.

### BR-LY-018 — Reporting and liability

Tenant reporting includes:

- points issued, redeemed, reversed, expired, and adjusted;
- current available and reserved balances;
- points aging and upcoming expiry;
- estimated redemption value by currency and policy version;
- active accounts and tier distribution;
- earn-to-redeem conversion;
- manual adjustments by actor/reason;
- referral/review/birthday award volume;
- reconciliation differences;
- negative accounts and abuse-review cases.

Outstanding points may create accounting obligations depending on program terms and applicable reporting standards. Finance should approve recognition, expected redemption/breakage, and reporting policy; IFRS Accounting Standards are maintained in the IFRS Foundation's official standards navigator (IFRS Foundation).

### BR-LY-019 — Audit and immutability

Audit program/rule/tier changes, enrollment, earning, reservation, release, redemption, restoration, reversal, expiry, tier changes, manual adjustments/approvals, suspensions, exports, and privileged account views.

Audit records must contain tenant, actor, action, target, request/correlation ID, before/after configuration where applicable, reason, and timestamp. Ledger entries and tier history are append-only.

### BR-LY-020 — Abuse and risk controls

- Prevent repeated event processing through source-event uniqueness.
- Detect refund-after-spend patterns, self-referral, circular referral, review farming, account farming, and birthday changes.
- Rate-limit preview/apply/adjustment endpoints.
- Establish per-order, daily, and account earning/redemption limits.
- Support account/program suspension and risk holds.
- Do not expose internal fraud rules to users.
- Require step-up authentication for privileged large adjustments.

OWASP recommends modeling and testing business workflows and invariants because ordinary authorization checks alone do not prevent business-logic abuse (OWASP, “Business Logic Security Cheat Sheet”).

## 7. Recommended State Models

### Program status

```text
draft → scheduled → active → paused → winding_down → inactive
```

### Account status

```text
active
suspended
closed
```

### Reservation status

```text
active → consumed
active → released
active → expired
```

### Points lot status

Derive status from remaining points and expiry where possible:

```text
available
reserved
consumed
expired
reversed
```

## 8. Recommended Data Model

### 8.1 `loyalty_programs`

Add or revise:

- `public_id` and tenant-unique `code`;
- `status`, `starts_at`, `ends_at`, `timezone`;
- `currency_id`;
- integer/rational earn and redemption configuration rather than ambiguous decimal semantics;
- `redemption_increment_points`;
- expiry, rounding, negative-balance, and tax-treatment policy fields;
- `current_rule_version_id`;
- `metadata` and lifecycle timestamps.

Recommended constraint:

```text
UNIQUE (tenant_id, code)
```

The original globally unique `code` should be tenant-scoped unless program codes are intentionally global.

### 8.2 `loyalty_program_versions`

Add an immutable version table containing the complete effective earn, redemption, expiry, exclusions, bonuses, and tier policy plus `effective_from`, `effective_to`, creator, and approval fields.

### 8.3 `loyalty_tiers`

Add:

- `tenant_id` for defense-in-depth scoping;
- stable `code`;
- `qualification_metric`;
- `threshold_value`;
- `evaluation_window_days`;
- `grace_period_days`;
- `status`, `sort_order`, and effective timestamps;
- validated `benefits` schema.

Use a translation table for tier names/descriptions rather than storing only one `name`.

### 8.4 `loyalty_accounts`

Recommended fields:

- `tenant_id`, `user_id`, `loyalty_program_id`;
- `status`;
- `points_balance`;
- `reserved_points`;
- `lifetime_points_earned`;
- `qualifying_points` or qualifying spend projection;
- `tier_id`, `tier_qualified_at`, `tier_expires_at`;
- `lock_version`;
- `last_activity_at`.

Recommended constraint:

```text
UNIQUE (tenant_id, user_id, loyalty_program_id)
```

The original `UNIQUE (tenant_id, user_id)` prevents future multiple-program support.

### 8.5 `loyalty_transactions`

Recommended fields:

- `public_id`, `tenant_id`, `loyalty_account_id`;
- `type` and signed `points`;
- `balance_before`, `balance_after`;
- `idempotency_key`, `source_event_key`;
- `program_version_id`;
- reference and reversal linkage;
- actor morph fields;
- `effective_at`, `created_at`;
- non-sensitive `calculation_snapshot` and metadata.

This table is append-only and should not have normal update/delete application paths.

Recommended constraints:

```text
UNIQUE (tenant_id, idempotency_key)
UNIQUE (tenant_id, source_event_key)
INDEX (tenant_id, loyalty_account_id, created_at)
```

### 8.6 `loyalty_point_lots`

| Field | Purpose |
|---|---|
| `tenant_id`, `loyalty_account_id` | Scope and owner |
| `source_transaction_id` | Credit transaction |
| `original_points` | Lot size |
| `remaining_points` | Unconsumed amount |
| `reserved_points` | Temporarily held amount |
| `earned_at`, `expires_at` | Expiry ordering |
| `status` | Operational state |
| `lock_version` | Concurrency protection |

### 8.7 `loyalty_redemption_reservations`

Store tenant, account, cart/order, requested/reserved points, monetary value, currency, policy version, status, idempotency key, and expiry. A reservation allocation child table maps reserved points to lots.

### 8.8 `loyalty_tier_histories`

Store account, previous/new tier, qualification metric/value, evaluation window, reason, effective dates, and rule version.

### 8.9 `order_loyalty_redemptions`

Store tenant, order, account, redemption transaction, points, monetary value, refunded/restored amounts, currency, and item/vendor allocation metadata.

## 9. Services and Contracts

Recommended services:

```text
LoyaltyAccountService
LoyaltyRuleResolver
LoyaltyEligibilityService
LoyaltyEarningService
LoyaltyLedgerService
LoyaltyLotAllocationService
LoyaltyRedemptionService
LoyaltyRefundService
LoyaltyExpiryService
LoyaltyTierService
LoyaltyBonusService
LoyaltyLiabilityService
LoyaltyReconciliationService
```

Recommended contract:

```php
interface LoyaltyServiceInterface
{
    public function getOrCreateAccount(
        int $tenantId,
        int $userId,
        int $programId
    ): LoyaltyAccount;

    public function award(AwardPointsData $data): LoyaltyTransaction;

    public function reserve(RedeemPointsData $data): LoyaltyRedemptionReservation;

    public function consume(ConsumeReservationData $data): LoyaltyTransaction;

    public function release(ReleaseReservationData $data): void;

    public function reverse(ReversePointsData $data): LoyaltyTransaction;

    public function restore(RestorePointsData $data): LoyaltyTransaction;

    public function evaluateTier(EvaluateTierData $data): LoyaltyTierResult;
}
```

Controllers validate, authorize, invoke application services, and return resources. They must not calculate awards, manipulate balances, or implement state transitions directly.

## 10. API Requirements

### User API

```http
GET    /api/user/v1/loyalty/account
GET    /api/user/v1/loyalty/transactions
GET    /api/user/v1/loyalty/expiring-points
POST   /api/user/v1/cart/loyalty-redemption/preview
PUT    /api/user/v1/cart/loyalty-redemption
DELETE /api/user/v1/cart/loyalty-redemption
```

### Tenant API

```http
GET    /api/tenant/v1/loyalty/program
PUT    /api/tenant/v1/loyalty/program
POST   /api/tenant/v1/loyalty/program/activate
POST   /api/tenant/v1/loyalty/program/pause
GET    /api/tenant/v1/loyalty/tiers
POST   /api/tenant/v1/loyalty/tiers
GET    /api/tenant/v1/loyalty/tiers/{tier}
PUT    /api/tenant/v1/loyalty/tiers/{tier}
POST   /api/tenant/v1/loyalty/tiers/{tier}/deactivate
GET    /api/tenant/v1/loyalty/accounts
GET    /api/tenant/v1/loyalty/accounts/{account}
POST   /api/tenant/v1/loyalty/accounts/{account}/adjustments
GET    /api/tenant/v1/loyalty/liability
POST   /api/tenant/v1/loyalty/exports
```

Financial adjustments use `POST` because they create auditable commands/ledger entries rather than replace account state.

### Platform Admin API

```http
GET    /api/admin/v1/loyalty/overview
GET    /api/admin/v1/loyalty/reconciliation
GET    /api/admin/v1/loyalty/risk-alerts
```

## 11. Permissions

### Tenant permissions

```text
loyalty.program.show
loyalty.program.manage
loyalty.program.activate
loyalty.tiers.show
loyalty.tiers.manage
loyalty.accounts.view
loyalty.accounts.adjust
loyalty.accounts.approve_large_adjustment
loyalty.liability.view
loyalty.export
```

### Platform permissions

```text
loyalty.programs.show_all
loyalty.reconcile
loyalty.risk_monitor
```

User access is governed by authentication, tenant context, and ownership policies rather than administrative ACL keys.

## 12. Events and Scheduled Jobs

### Consumed domain events

- `OrderItemDelivered` or `OrderDelivered`
- `OrderCancelled`
- `RefundCompleted`
- `ReturnCompleted`
- `ReviewPublished`
- `ReviewRemovedForViolation`
- `ReferralQualified`

### Published events

- `PointsEarned`
- `PointsReserved`
- `PointsRedeemed`
- `PointsRestored`
- `PointsReversed`
- `PointsExpiring`
- `PointsExpired`
- `LoyaltyTierChanged`
- `LoyaltyAccountSuspended`

### Scheduled jobs

| Job | Suggested schedule | Purpose |
|---|---|---|
| `ExpireLoyaltyReservationsJob` | Every 5–10 minutes | Release abandoned checkout holds |
| `ExpireLoyaltyPointsJob` | Daily per tenant timezone | Expire remaining eligible lots |
| `NotifyExpiringPointsJob` | Daily | Send configured pre-expiry reminders |
| `AwardBirthdayPointsJob` | Daily per tenant timezone | Award once-per-year eligible bonus |
| `RecalculateLoyaltyTiersJob` | Daily/weekly | Reconcile tier qualification |
| `ReconcileLoyaltyBalancesJob` | Daily | Compare account projection with ledger/lots |
| `GenerateLoyaltyExportJob` | On demand | Build authorized large exports |

All consumers and jobs use source-event/idempotency keys and dispatch dependent work after database commit.

## 13. Security and Privacy Requirements

- Include tenant identifiers in database queries, cache keys, locks, job uniqueness keys, metrics, and export paths.
- Reject tenant context supplied only by request parameters when it conflicts with authenticated context.
- Rate-limit redemption previews, applications, referral submissions, and administrative adjustments.
- Protect manual adjustments with step-up authentication and maker-checker controls.
- Minimize birthday/referral personal data and document lawful purpose/retention.
- Redact risk signals and personal data from routine logs and notifications.
- Use non-sequential public identifiers for exposed resources.
- Prevent CSV/Excel formula injection in exports.
- Audit bulk exports and privileged account access.
- Define account merge, user deletion, anonymization, and tenant offboarding behavior without destroying required financial history.

## 14. Implementation Plan

### Phase 1 — Domain and schema foundation

- Finalize program scope, money/points conversion, qualifying spend, rounding, expiry, and negative-balance policies.
- Create enums, program versions, accounts, immutable transactions, points lots, reservations, allocations, and tier history.
- Add tenant-aware uniqueness/check constraints and indexes.
- Implement policies, repositories, models, factories, and test fixtures.
- Add ledger and balance invariants.

### Phase 2 — Program administration

- Implement program draft/edit/version/activation/pause flows.
- Implement translations and tier CRUD/deactivation.
- Add effective dating and policy snapshots.
- Implement manual adjustments with limits and secondary approval.
- Add audit events and admin reporting endpoints.

### Phase 3 — Purchase earning and reversals

- Consume delivered-order/item events idempotently.
- Implement qualifying-spend and multiplier calculation.
- Create earned lots and ledger credits.
- Implement cancellations, returns, refunds, and proportional clawbacks.
- Publish settlement allocation metadata.

### Phase 4 — Checkout redemption

- Add balance/eligibility preview.
- Implement cart reservations and lot allocations.
- Integrate loyalty adjustment into PriceResolver/TaxService.
- Consume/release reservations on order lifecycle events.
- Support mixed coupon, loyalty, gift-card, and gateway flows.

### Phase 5 — Expiry and tiers

- Implement FIFO lot consumption and expiry.
- Add pre-expiry notifications and restored-points expiry policy.
- Implement tier evaluation, upgrade/downgrade history, grace periods, and multipliers.
- Add scheduled reconciliation.

### Phase 6 — Special bonuses

- Implement first-order, verified-review, qualified-referral, and birthday bonuses.
- Add per-event idempotency and abuse controls.
- Apply privacy minimization and retention rules.
- Add risk review/suspension workflows.

### Phase 7 — Reporting and hardening

- Implement liability, aging, tier, engagement, adjustment, and negative-account reports.
- Add asynchronous exports and reconciliation dashboards.
- Run concurrency, tenant-isolation, idempotency, abuse, and performance tests.
- Review financial/accounting and consumer terms.
- Write operational runbooks.

## 15. Testing Requirements

### Unit tests

- Earn/redemption ratio and rounding.
- Qualifying-spend exclusions.
- Multiplier order and caps.
- FIFO lot allocation and partial expiry.
- Redemption limits and increments.
- Refund/clawback allocation.
- Tier qualification and grace periods.
- State transitions and idempotency keys.

### Feature tests

- Every guard and permission combination.
- Wrong tenant/account returns `404`.
- Account creation uniqueness.
- Program version/effective-date behavior.
- Manual adjustment approval.
- User account/history/expiry visibility.
- Export authorization at request and download.

### Integration tests

- Delivered item earning.
- Partial delivery and partial refund.
- Review/referral/birthday bonus events.
- PriceResolver and TaxService integration.
- Gift card plus loyalty plus gateway checkout.
- Settlement funding allocation.
- Notification deduplication.

### Concurrency tests

- Two carts reserve the same balance.
- Reservation expiry races with order confirmation.
- Duplicate delivered/refund/review/referral events.
- Redemption races with manual debit or expiry.
- Tier recalculation races with earn reversal.

### Security and abuse tests

- Cross-tenant IDs and cache-key collision.
- Repeated first-order/referral/review/birthday awards.
- Refund-after-spend behavior.
- Unauthorized or self-approved adjustments.
- Rate-limit bypass attempts.
- Sensitive-data leakage and CSV formula injection.

### Critical marketplace scenario

Given the same user purchases from tenant A and tenant B, and one order contains multiple vendors:

- each tenant balance remains independent;
- tenant A rules never calculate tenant B events;
- earning occurs only on eligible delivered items;
- redemption is allocated across eligible vendor lines deterministically;
- settlement receives tenant-funded loyalty allocation;
- a partial refund reverses only the related earning and redemption shares;
- no retry produces duplicate points.

## 16. MVP Scope

### Include

- One active loyalty program per tenant.
- Tenant-scoped user accounts.
- Purchase earning on delivered orders/items.
- Immutable ledger and expiring points lots.
- Checkout preview, reservation, partial redemption, and release.
- Refund/cancellation clawback and redemption restoration.
- Minimum/increment/percentage redemption limits.
- Tier labels, thresholds, earn multipliers, and history.
- Manual adjustments with audit and approval thresholds.
- First-order bonus.
- Expiry reminders and daily reconciliation.
- Basic liability, aging, engagement, and export reports.

### Defer

- Vendor-funded earn boosts and settlement sharing.
- Cross-tenant or coalition programs.
- Point transfers, gifting, pooling, or household accounts.
- Cross-currency redemption.
- Paid point purchases.
- Complex tier benefits owned by Shipping/Support/Pricing.
- Gamification, challenges, badges, and missions.
- Referral/review/birthday bonuses if their source modules or risk controls are not stable.
- Predictive personalization.

## 17. KPIs and Operational Metrics

- Repeat purchase and purchase-frequency lift.
- Active loyalty members.
- Earn and redemption rates.
- Outstanding points and estimated redemption value.
- Points aging, expiration, and breakage rate.
- Average time from earn to redemption.
- Tier distribution and movement.
- Incremental revenue/order value from loyalty members.
- Manual adjustment volume by actor/reason.
- Negative-balance and suspected-abuse cases.
- Ledger reconciliation differences, target zero.
- Duplicate award/redemption incidents, target zero.

## 18. Open Business Decisions

1. Is enrollment automatic or opt-in?
2. What spend components qualify: tax, shipping, fees, coupon-funded, and gift-card-paid portions?
3. Do points accrue per delivered order or delivered order item?
4. What is the exact earn/redemption rounding policy?
5. Can an account become negative after a refund, and what is the floor?
6. What expiry and restored-points grace policy applies?
7. Which tier qualification metric and evaluation window are used?
8. Are tier benefits limited to labels/multipliers in MVP?
9. Are birthday, review, and referral bonuses in MVP?
10. How is loyalty redemption treated for tax in each jurisdiction?
11. How is outstanding loyalty value recognized by Finance?
12. What limits and maker-checker thresholds apply to manual adjustments?

## 19. Definition of Done

The feature is complete when:

- every record, query, event, job, cache entry, and export is tenant-scoped;
- balances are reproducible from the immutable ledger and points lots;
- eligible purchases earn only after delivery/fulfillment;
- loyalty-funded value does not create an earn-redeem loop;
- duplicate events cannot award, redeem, restore, or expire points twice;
- concurrent checkouts cannot overspend available points;
- partial redemption and FIFO expiry work correctly;
- cancellation/refund produces deterministic restoration and clawback entries;
- tier evaluation uses qualifying activity rather than spendable balance by default;
- tenant-funded redemption is allocated correctly for multi-vendor settlement;
- liability/aging reports reconcile with operational balances;
- birthday/referral data follows privacy-minimization rules;
- authorization, concurrency, idempotency, abuse, and recovery tests pass;
- accounting, tax, expiry, and customer-terms decisions are documented;
- operational runbooks cover reconciliation failure, duplicate events, negative balances, and policy migration.

## Works Cited

IFRS Foundation. “IFRS Accounting Standards Navigator.” *IFRS Foundation*, [https://www.ifrs.org/issued-standards/list-of-standards/](https://www.ifrs.org/issued-standards/list-of-standards/).

Information Commissioner's Office. “Previously Asked Questions: Data Minimisation.” *ICO*, [https://ico.org.uk/for-organisations/advice-and-services/innovation-advice/previously-asked-questions/](https://ico.org.uk/for-organisations/advice-and-services/innovation-advice/previously-asked-questions/).

Laravel. “Cache: Atomic Locks.” *Laravel 12.x Documentation*, [https://laravel.com/docs/12.x/cache#atomic-locks](https://laravel.com/docs/12.x/cache#atomic-locks).

Laravel. “Database: Database Transactions.” *Laravel 12.x Documentation*, [https://laravel.com/docs/12.x/database#database-transactions](https://laravel.com/docs/12.x/database#database-transactions).

Laravel. “Query Builder: Pessimistic Locking.” *Laravel 12.x Documentation*, [https://laravel.com/docs/12.x/queries#pessimistic-locking](https://laravel.com/docs/12.x/queries#pessimistic-locking).

OWASP Foundation. “Business Logic Security Cheat Sheet.” *OWASP Cheat Sheet Series*, [https://cheatsheetseries.owasp.org/cheatsheets/Business_Logic_Security_Cheat_Sheet.html](https://cheatsheetseries.owasp.org/cheatsheets/Business_Logic_Security_Cheat_Sheet.html).

OWASP Foundation. “Multi Tenant Security Cheat Sheet.” *OWASP Cheat Sheet Series*, [https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html).
