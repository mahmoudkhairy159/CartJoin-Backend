# Loyalty Program — Business-Complete Implementation

> **Status**: In Review
> **Spec Type**: IMPLEMENT
> **Phase**: 10 — Gift Cards, Loyalty & Store Wallet
> **Feature ID**: 060
> **Module**: `Modules/Loyalty/`

## Overview

Loyalty gives each tenant an independent, tenant-funded customer rewards program with reproducible points balances, delivery-triggered earning, safe checkout redemption, deterministic refund handling, expiring points, tier progression, controlled adjustments, notifications, and liability reporting. It protects customers and tenants through immutable history, effective-dated rules, atomic reservations, tenant isolation, and abuse controls.

## Problem / Current State

`Modules/Loyalty/` was originally scaffolded but not implemented. It contained four basic models, five migrations, filters, a translated program name, empty Admin/Tenant/Vendor route files, and a placeholder User resource controller. It had no application services, tenant-scoped repositories, service/integration contracts, ACL catalogs, real API resources or requests, domain listeners, scheduled jobs, exports, tests, point lots, reservations, versioned rules, tier history, redemption allocations, reconciliation, or reporting. Repository interfaces are intentionally not part of the target architecture; services inject concrete repositories.

The existing schema cannot satisfy the business requirements safely:

- program codes are globally unique instead of tenant-unique;
- account uniqueness excludes the program, blocking future multiple-program support;
- transactions are mutable rows without balance-before, event/idempotency keys, version snapshots, or reversal links;
- a transaction-level expiry timestamp cannot track partially consumed expiring points;
- immediate debit has no checkout reservation model and permits double-spend races;
- tiers lack tenant defense-in-depth, translations, effective dates, qualification policy, and membership history;
- program configuration is not effective-dated or reproducible for historical awards and redemptions.

## Outcome

After implementation, a tenant can operate one default loyalty program whose historical decisions remain reproducible. Customers can see their own available, reserved, expiring, and tier balances; preview and reserve points without overspending; earn only on eligible delivered value; and receive deterministic restoration or clawback after cancellations and refunds. Tenant and platform operators can reconcile the ledger, review privileged activity, export safe reports, and measure outstanding liability without crossing tenant boundaries.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Cross-tenant operational overview, reconciliation status, and risk monitoring | All tenants, explicit platform permissions |
| Tenant Admin | `tenant-api` | Configure and activate the program, manage tiers, inspect accounts, request/approve adjustments, view reports, request exports | Current tenant only |
| Customer | `user-api` | View own account/history/tier/expiring points; preview, apply, and remove a cart reservation | Own user account in the resolved tenant |
| System | Internal | Consume eligible commerce events, expire reservations/points, evaluate tiers, notify, reconcile, and generate exports | Explicit tenant carried by every event/job |
| Vendor Admin | None in MVP | No loyalty administration or customer-balance access | Vendor-funded programs deferred |

## User Stories

### User Story 1 — Safe customer earning and balance (Priority: P1)

As a **Customer**, I want eligible points to appear only after delivered purchases and to remain traceable, so that my balance is accurate and understandable.

**Independent test**: Deliver eligible items for one tenant, replay the delivery event, and inspect the customer account and history in two tenants; only one award exists in the correct tenant and the balance is reproducible from its ledger and lots.

**Acceptance scenarios**:

1. Given an active program and eligible delivered value, when delivery is recorded, then one version-referenced credit and matching point lot are posted.
2. Given the same delivery event is replayed, when it is processed again, then no duplicate points are created.
3. Given a customer has balances in two tenants, when either account is viewed, then only the resolved tenant's balance and history are visible.

### User Story 2 — Atomic checkout redemption (Priority: P1)

As a **Customer**, I want to preview and reserve an allowed number of points at checkout, so that the quoted discount is authoritative and concurrent carts cannot overspend my balance.

**Independent test**: With 1,000 available points, submit two concurrent 800-point reservations; total active reservations and redemptions never exceed 1,000, and a released reservation restores availability without posting a redemption debit.

**Acceptance scenarios**:

1. Given an eligible cart, when redemption is previewed, then the response shows requested/applicable points, monetary value, cap reason, expiry impact, and remaining payable amount without changing balance.
2. Given enough available points, when redemption is applied, then a short-lived lot-backed reservation is created atomically.
3. Given an active reservation, when the order is confirmed, then it is consumed exactly once and one immutable redemption debit is posted.
4. Given checkout fails, times out, is removed, or is cancelled before confirmation, when release occurs, then reserved points become available and no permanent debit remains.

### User Story 3 — Deterministic cancellations and refunds (Priority: P1)

As a **Tenant Finance Operator**, I want refunded value to restore redeemed points and claw back earned points proportionally, so that customer balances and loyalty liability remain correct.

**Independent test**: Partially refund one item in a multi-vendor delivered order; only that item's proportional earn and redemption allocation are reversed, the original entries remain immutable, and replaying the refund creates nothing additional.

**Acceptance scenarios**:

1. Given a partial refund, when it succeeds, then compensating entries reference the original earn/redemption and use deterministic item-level rounding.
2. Given earned points were already spent, when clawback exceeds availability, then the configured bounded-negative policy applies and further redemption is blocked.
3. Given a duplicate cancellation/return/refund event, when processed, then no value is restored or reversed twice.

### User Story 4 — Governed program and tiers (Priority: P2)

As a **Tenant Admin**, I want to configure effective-dated earning, redemption, expiry, exclusion, tier, and notification rules, so that business changes affect future activity without rewriting history.

**Independent test**: Activate version 1, earn points, activate version 2 with different ratios, then prove the old award remains reproducible under version 1 while new activity uses version 2.

**Acceptance scenarios**:

1. Given a draft program version, when it is activated, then it becomes the tenant's only current default version at its effective time.
2. Given financial history exists, when a program or referenced tier is removed, then hard deletion is rejected and a supported inactive/wind-down transition is required.
3. Given tier thresholds, when they overlap or fail to increase monotonically, then configuration is rejected.

### User Story 5 — Controlled adjustments and account risk (Priority: P2)

As a **Tenant Admin**, I want auditable, limited manual credits/debits with maker-checker approval for large changes, so that support actions cannot silently alter financial value.

**Independent test**: Submit an above-threshold adjustment; it remains pending, the submitter cannot approve it, a different authorized approver posts it once, and the audit record captures actor, reason, before/after, and correlation ID.

**Acceptance scenarios**:

1. Given an ordinary adjustment within the actor's limit, when submitted with a reason and idempotency key, then one immutable compensating entry is posted.
2. Given an above-threshold adjustment, when the same actor attempts approval, then self-approval is rejected.
3. Given a suspended account, when earning or redemption is attempted, then it is rejected while history remains viewable by authorized actors.

### User Story 6 — Expiry, tiers, and customer communication (Priority: P2)

As a **Customer**, I want earliest-expiring points used first and timely notices about expiry and tier movement, so that rewards behave predictably.

**Independent test**: Create multiple lots with different expiries, reserve/redeem part of the balance, run reminder and expiry processing twice, and prove FIFO allocation, no premature expiry, no duplicate notice, and correct tier history.

**Acceptance scenarios**:

1. Given several available lots, when points are reserved, then earliest-expiring lots are allocated first and ties use oldest creation time.
2. Given configured reminder offsets, when each threshold is reached, then one non-duplicate transactional notice is sent without risk metadata.
3. Given qualifying activity crosses or falls below a threshold, when evaluation occurs, then the tier change and evaluation snapshot are recorded with any configured grace period.

### User Story 7 — Reconciliation, liability, and exports (Priority: P3)

As a **Tenant Finance Operator**, I want aging, liability, engagement, adjustment, negative-account, and reconciliation reporting, so that the program can be operated and accounted for safely.

**Independent test**: Compare a tenant's account projections to ledger/lots, produce a liability report by currency and policy version, and request an export; totals reconcile, the export is asynchronous and formula-safe, and another tenant cannot access it.

**Acceptance scenarios**:

1. Given consistent records, when reconciliation runs, then the difference is zero.
2. Given a mismatch, when reconciliation runs, then it records an actionable alert without silently rewriting history.
3. Given a large export request, when authorized, then it is queued, tenant-scoped at generation and download, audited, and protected from spreadsheet formula injection.

## Functional Requirements

### Tenant, identity, and lifecycle

**REQ-060-001**: Every program, version, tier, account, point lot, ledger entry, reservation/allocation, redemption allocation, tier history, adjustment approval, report, export, event, job, cache key, and lock MUST carry or derive one trusted tenant context; cross-tenant resource access returns `404`.
- Acceptance: Tenant A identifiers cannot reveal or mutate Tenant B data through APIs, events, jobs, exports, caches, or concurrency locks.
- Source: BR-LY-001; constitution Principles I and IV.

**REQ-060-002**: The MVP MUST allow one active default program per tenant while uniquely identifying accounts by tenant, user, and program and preserving a migration path to multiple programs.
- Acceptance: Two tenants may use the same program code; one tenant cannot create duplicate codes or duplicate accounts for the same user/program.
- Source: BR-LY-001, BR-LY-003, BR-LY-004.

**REQ-060-003**: Programs and accounts MUST follow explicit lifecycle states. Pausing/deactivation stops new earning and redemption without deleting balances/history, and programs with financial history or referenced tiers cannot be hard-deleted.
- Acceptance: A paused program rejects a new earn/reservation but retains authorized history; deactivation requires a wind-down, published expiry, or migration choice for outstanding points.
- Source: BR-LY-003, BR-LY-004, BR-LY-014.

### Program rules and reproducibility

**REQ-060-004**: Tenant admins MUST configure effective-dated, immutable program versions covering earn/redemption ratios, increments/caps, qualifying status and exclusions, expiry/restoration, bonuses, stacking/rounding, negative balance, tiers, notifications, and operational limits.
- Acceptance: Every financial/points event references the exact effective version and snapshot inputs; editing current configuration never changes historical calculation results.
- Source: BR-LY-002, BR-LY-014.

**REQ-060-005**: Program currency MUST match the resolved commerce currency; cross-currency redemption is rejected in MVP, and tax treatment/order of adjustments remains owned by Pricing/Tax policy.
- Acceptance: A mismatched-currency preview/reservation fails without changing points, while the final quote uses the Pricing/Tax-authoritative ordering and rounding policy.
- Source: BR-LY-001, BR-LY-009, BR-LY-010.

### Accounts, ledger, and lots

**REQ-060-006**: Accounts MUST be created idempotently on the first eligible event or explicit enrollment; guest activity earns nothing until a verified user-account claim links it.
- Acceptance: Concurrent enrollment creates one account; unclaimed guest orders do not produce points.
- Source: BR-LY-004.

**REQ-060-007**: Every points change MUST be represented by an immutable signed ledger entry containing balance before/after, type, event/idempotency identifiers, actor/reference, rule version, effective time, reversal linkage, and non-sensitive calculation metadata.
- Acceptance: Posted entries cannot be updated/deleted; corrections create linked compensating entries; duplicate source/idempotency keys are rejected.
- Source: BR-LY-007, BR-LY-019.

**REQ-060-008**: Every expirable credit MUST create a lot with original, remaining, reserved, earned, and expiry values. Reservations/redemptions consume earliest-expiring available lots first, then oldest creation time; expiry debits only remaining unreserved points.
- Acceptance: Partial redemption followed by expiry affects only the remaining amount in the correct lot and is idempotent.
- Source: BR-LY-008.

**REQ-060-009**: Account cached projections (posted balance, reserved points, available points, lifetime earned, qualifying activity) MUST reconcile to immutable ledger/lots; reservations never alter posted balance until consumption.
- Acceptance: Available points always equal posted balance minus active reservations, subject to any negative-balance block.
- Source: BR-LY-004, BR-LY-007, BR-LY-011.

### Purchase earning and bonuses

**REQ-060-010**: Purchase points MUST accrue idempotently per delivered order item/allocation, never on placement/payment alone. Qualifying spend excludes loyalty-funded value and tenant-configured ineligible components; rounding and multiplier order are versioned and reproducible.
- Acceptance: A partially delivered multi-vendor order earns only for delivered eligible items; replay creates no duplicate; loyalty-funded value earns zero points.
- Source: BR-LY-005.

**REQ-060-011**: The MVP MUST support a once-per-program first-qualifying-order bonus. Review, referral, and birthday bonuses remain disabled until their source/risk prerequisites are available, but the rule/version and idempotent bonus architecture MUST accommodate them without changing the ledger model.
- Acceptance: The first delivered qualifying order earns the bonus once; cancelled/fully returned first orders follow the configured eligibility restoration rule.
- Source: BR-LY-006 and MVP Scope.

### Redemption and checkout

**REQ-060-012**: Preview MUST be side-effect free and validate account/program status, ownership, tenant, currency, minimum, increment, available balance, cart eligibility, exclusions, cap, and current policy version using server-authoritative prices.
- Acceptance: Preview returns requested/applicable points, monetary value, cap reason, expiration impact, and remaining payable amount without creating ledger or reservation records.
- Source: BR-LY-009.

**REQ-060-013**: Applying points MUST create/update a short-lived, lot-backed reservation atomically; deterministic row locking and uniqueness/conditional constraints MUST prevent overspending across concurrent carts.
- Acceptance: Two simultaneous reservations cannot reserve/redeem more than the account's available balance.
- Source: BR-LY-011.

**REQ-060-014**: Confirmation MUST consume a reservation exactly once and post one redemption debit; cart removal, failure, timeout, or pre-confirmation cancellation MUST release it. Expiry racing with confirmation MUST result in exactly one terminal outcome.
- Acceptance: Replayed confirmation/release events do not duplicate value, and every reservation ends as consumed, released, or expired.
- Source: BR-LY-011.

**REQ-060-015**: Loyalty MUST provide an authorized tenant-funded adjustment and deterministic eligible item/vendor allocations to checkout/settlement; it MUST NOT calculate the replacement grand total, tax, gateway amount, or vendor settlement itself.
- Acceptance: A multi-vendor redemption allocation sums exactly to the loyalty discount and is reversible using the original allocation.
- Source: BR-LY-010, BR-LY-016.

### Cancellation, refund, and negative balances

**REQ-060-016**: Successful cancellation/return/refund events MUST restore redeemed points and reverse earned points proportionally at order-item level through linked compensating entries with deterministic rounding and duplicate-event protection.
- Acceptance: A partial refund changes only the affected allocation; a full refund restores/reverses the full eligible amounts; retries change nothing.
- Source: BR-LY-012.

**REQ-060-017**: If clawback exceeds available points, the MVP MUST allow a tenant-configured bounded negative balance, offset future earnings until zero, block redemption while negative, and create a risk signal; the floor cannot be breached.
- Acceptance: A refund-after-spend reaches no lower than the configured floor and future credits reduce the debt before becoming spendable.
- Source: BR-LY-012, BR-LY-020.

### Tiers and adjustments

**REQ-060-018**: Tiers MUST have tenant-scoped stable codes, localized names, monotonic non-overlapping thresholds, a versioned qualifying metric/window, earn multiplier, effective dates, optional downgrade grace, and append-only membership history. MVP benefits are labels and multipliers only.
- Acceptance: Redemption alone never downgrades a tier based on earned activity; every upgrade/downgrade records prior/new tier, reason, window, value, and version.
- Source: BR-LY-013, BR-LY-014.

**REQ-060-019**: Manual adjustments MUST require permission, signed direction/points, reason code, explanation, actor, idempotency key, and credit expiry rule; limits and negative floors apply, with maker-checker approval and step-up verification above a configurable threshold.
- Acceptance: A large adjustment cannot post without a different authorized approver, and no actor can approve their own request.
- Source: BR-LY-015, BR-LY-020.

### Notifications, reporting, audit, and abuse

**REQ-060-020**: Transactional notifications MUST cover earn, redeem, restore, reverse, expiry warning/expiry, manual adjustment, tier change, and suspension, deduplicated by source event/template and free of sensitive risk metadata.
- Acceptance: Replaying an event never sends a duplicate notification; configurable reminder offsets are honored in tenant timezone.
- Source: BR-LY-017.

**REQ-060-021**: Tenant reporting MUST include issued/redeemed/reversed/expired/adjusted points, available/reserved/negative balances, aging/upcoming expiry, estimated value by currency/version, activity/tier distribution, adjustment/bonus volumes, and reconciliation differences; platform reporting is aggregate/operational only.
- Acceptance: Liability and aging totals reconcile with ledger/lots for the same cut-off and tenant.
- Source: BR-LY-018.

**REQ-060-022**: Large exports MUST run asynchronously, remain tenant-scoped during generation and download, prevent spreadsheet-formula injection, expire securely, and be audited.
- Acceptance: Another tenant cannot discover/download an export, and cells beginning with executable formula characters are neutralized.
- Source: BR-LY-018, Security and Privacy Requirements.

**REQ-060-023**: Privileged views, lifecycle/configuration changes, enrollment, all ledger/reservation/tier/adjustment actions, suspensions, reconciliation, and exports MUST produce audit records with tenant, actor, action, target, correlation ID, safe before/after, reason, and time.
- Acceptance: Each privileged workflow can be reconstructed without exposing sensitive risk data.
- Source: BR-LY-019.

**REQ-060-024**: The feature MUST enforce configurable per-order/daily/account limits, rate limits on preview/apply/adjustment, source-event uniqueness, account/program suspension and risk holds, and signals for refund-after-spend and repeated bonus abuse without disclosing fraud rules.
- Acceptance: Limits reject excess activity without changing balances; risk details are visible only to explicitly authorized operators.
- Source: BR-LY-020.

**REQ-060-025**: Scheduled processing MUST expire reservations, expire lots, send reminders, evaluate tiers, reconcile balances, and generate requested exports with explicit tenant context, idempotency, after-commit dispatch, and overlap protection.
- Acceptance: Running every schedule twice produces the same financial outcome and never crosses tenant/timezone boundaries.
- Source: BR-LY-008, BR-LY-013, Events and Scheduled Jobs.

**REQ-060-026**: Every persisted closed-set/enum field MUST use an integer-backed `TINYINT` column whose first valid value is `1` and whose remaining values are positive integers; value `0` is never a valid enum state. Every persisted Boolean flag MUST use a `TINYINT` column constrained and validated to exactly `0` or `1`, rather than a database Boolean type.
- Acceptance: Schema inspection finds no native database enum or Boolean columns in Loyalty; enum definitions are integer-backed from `1`, and all Boolean writes reject values outside `0` and `1`.
- Source: project schema convention clarified 2026-08-05.

## Success Criteria

- 100% of cross-tenant record requests return `404`, and no query/job/cache/lock/export path mixes tenant data.
- 100% of ledger events and program decisions can be reproduced from immutable entries, lots, allocations, and the referenced effective rule version.
- Duplicate delivery, confirmation, cancellation, refund, return, expiry, and bonus events create zero duplicate points/value.
- With 1,000 available points, any concurrent reservation attempts result in at most 1,000 total active reserved plus consumed points.
- Every reservation reaches exactly one terminal state, and account available balance reconciles after races and retries.
- Partial delivery/refund scenarios reconcile exactly at item and vendor-allocation level using deterministic rounding.
- Ledger/lots/account projection reconciliation differences are zero in normal operation; mismatches create alerts and never silently rewrite history.
- 100% of above-threshold adjustments require a distinct authorized approver and preserve an audit trail.
- Expiry never consumes reserved or already-consumed points and never occurs before the lot's tenant-timezone expiry.
- Authorized users can retrieve current account, history, tier, and expiring-points views within 2 seconds for 95% of ordinary requests under expected load.
- Large exports are queued, tenant-isolated, auditable, and formula-safe; request handling completes without waiting for file generation.
- All Loyalty enum/status columns are positive integer `TINYINT` values beginning at `1`, while every Boolean flag is a `TINYINT` restricted to `0` or `1`.

## Tenant Isolation Rules

- Tenant context comes only from the authenticated/resolved context or an explicit tenant carried by a trusted internal event/job; it is never accepted from a request body.
- Repository methods centralize manual tenant filters for every tenant-owned read/write until a global tenant scope exists.
- User ownership is enforced in addition to tenant scope. Inaccessible account, transaction, lot, reservation, tier, and export identifiers return `404`.
- Internal events/jobs validate tenant consistency across account, program, cart/order, item, refund, and allocation references before mutation.
- Cache, lock, idempotency, metric, notification, and export keys include tenant identity.
- Vendor Admin has no Loyalty surface in MVP and vendor relationships grant no customer-program access.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|---|---|---|
| Loyalty Program | Tenant-owned lifecycle and default program identity | Yes |
| Program Version | Immutable effective-dated earn/redemption/expiry/tier/risk policy | Yes |
| Loyalty Tier + Translation | Stable qualification tier and localized presentation | Yes |
| Loyalty Account | User's status and reconciled projections for one program | Yes + user |
| Points Transaction | Immutable signed ledger entry and reversal linkage | Yes |
| Point Lot | Remaining/reserved portion of an earned credit and its expiry | Yes |
| Redemption Reservation | Temporary checkout hold with policy/currency snapshot | Yes + user/cart |
| Reservation Allocation | Points reserved from a specific lot | Yes |
| Order Loyalty Redemption | Consumed points/value and refundable item/vendor allocation | Yes + order |
| Tier History | Append-only qualification and membership transition | Yes |
| Adjustment Request | Maker-checker workflow for privileged manual value changes | Yes |
| Loyalty Export | Authorized asynchronous report artifact | Yes |
| Risk Alert | Restricted signal for abuse/manual review | Yes |

## Reference Modules

- `GiftCard` — current reservation, immutable ledger, restoration, expiry, liability, reconciliation, export, event, and job patterns.
- `Order` — live delivery/cancellation events and order/item tenant ownership.
- `Refund` — successful refund lifecycle and deterministic order-item allocation patterns.
- `Pricing` and `Cart` — server-authoritative quote pipeline and cart-owned adjustment application.
- `SettlementPayout` — vendor/item allocation consumption and finance-facing boundaries.
- `Notification` — queued, tenant-aware transactional notifications.

## Documentation Sources

- `documentation/Feature Business Requirements/loyalty-business-requirements-and-implementation-plan.md` (primary loyalty business authority)
- `documentation/modules/loyalty.md` (legacy baseline; superseded where the feature requirements are more specific)
- `documentation/business-rules.md` (checkout, reporting, audit, and zero-total order rules)
- `documentation/architecture.md` and `documentation/ai-context.md` (module surfaces and implementation conventions)
- `documentation/multitenancy.md` (tenant isolation checklist)
- `documentation/database.md` and `documentation/dependency-map.md` (schema order and dependencies)
- `.specify/memory/constitution.md` (non-negotiable engineering authority)

## Edge Cases

- Program/rule changes occur between preview, reservation, and order confirmation: confirmation revalidates the pinned/current policy as specified and safely rejects or recomputes rather than silently changing value.
- Reservation expiry races with order confirmation: row locks and terminal-state transition rules allow exactly one winner.
- Lot expiry races with reservation/manual debit/refund restoration: deterministic lock order and allocation state prevent double consumption.
- A refund arrives after earned points were spent: bounded negative balance applies, future earning offsets debt, and redemption remains blocked.
- A restored lot's original expiry has passed: apply the versioned minimum grace rule and record the choice.
- A leap-day birthday or changed profile date is encountered: birthday bonuses are deferred in MVP; future enablement must use tenant timezone and once-per-program-year uniqueness.
- A program is paused with active reservations: no new reservations/earning are allowed; existing reservations follow explicit consume/release policy.
- A user is merged/anonymized or a tenant is offboarded: preserve required financial history while minimizing personal identifiers.
- A zero-total order uses loyalty with gift card/coupon: checkout still creates the normal synthetic system-credit payment flow; loyalty does not bypass Order/Payment state transitions.

## Assumptions

- Enrollment is automatic and lazy on the first eligible event, with explicit enrollment also supported; there is no separate opt-in workflow in MVP.
- Earning is per delivered order item/allocation. Default qualifying spend is eligible item value after discounts, excluding loyalty-funded value, tax, shipping, and fees; coupon/gift-card treatment remains explicit in each program version.
- Points and allocations use integers/minor units with floor rounding after the versioned multiplier order; monetary arithmetic never uses floats.
- The MVP negative-balance strategy is a configurable bounded floor with future-earn offset and redemption block.
- Restored points retain original expiry when still future-dated; otherwise a configurable minimum grace period applies.
- Tier qualification defaults to rolling qualifying points and supports a versioned window; MVP benefits are localized labels and earn multipliers only.
- First-order bonus is in MVP. Birthday, published-review, and referral bonuses are schema/contract-ready but disabled until source modules and risk controls are explicitly enabled.
- Tax treatment is selected by Pricing/Tax jurisdiction policy; Loyalty supplies adjustment/allocation inputs only.
- Finance configures the reporting redemption-value ratio/version; accounting recognition and breakage policy require business approval outside code.
- Manual-adjustment limits and maker-checker thresholds are tenant configuration with safe platform defaults, not hard-coded global amounts.
- PHP enums are integer-backed and assign contiguous positive values beginning at `1`; API resources may expose stable names/labels while persistence uses those integer values. Boolean model casts may expose `bool` in PHP, but their database columns remain `TINYINT` values `0` or `1`.

## Dependencies

- **Requires**: `Core`, `Tenant`, `User`, `Currency`, `Cart`, `Pricing`, `Order`, `Payment`, `Refund`, `Notification`; `SettlementPayout` consumes allocation data. These modules now contain live implementation and must be integrated through contracts/events rather than model-layer shortcuts.
- **Enables**: tenant retention programs, finance liability reporting, loyalty-aware zero-total checkout, and later referral/review/birthday rewards and vendor-funded campaigns.

## Out of Scope

- Vendor-funded earn boosts or vendor program administration.
- Cross-tenant/coalition programs, point transfer/gifting/pooling, household accounts, or cross-currency redemption.
- Paid point purchase, gamification, challenges, badges, missions, and predictive personalization.
- Complex tier benefits owned by Shipping, Support, or PriceList/Pricing.
- Enabling birthday, review, or referral awards before their source/risk contracts are verified.
- External payment refunds, order-delivery decisions, tax calculation, or vendor settlement calculation.
- Rewriting historical ledger entries or silently migrating prior rule versions.

## Clarifications

### Session 2026-08-05

- Q: Which source governs when legacy loyalty documentation conflicts? → A: The feature-level loyalty business requirements govern business behavior; the constitution governs engineering rules; `documentation/modules/loyalty.md` remains a legacy baseline only.
- Q: Is earning triggered at order confirmation or delivery? → A: Earning is idempotent per delivered order item/allocation; confirmation is the redemption-consumption boundary, not the earning boundary.
- Q: Does checkout preview immediately debit points? → A: No. Preview is side-effect free; apply creates a short-lived lot-backed reservation; order confirmation consumes it into an immutable debit.
- Q: How does refund-after-spend behave in MVP? → A: Use a configurable bounded negative balance, offset future earnings, block redemption while negative, and emit a restricted risk signal.
- Q: Which optional rewards and tier benefits are included? → A: First-order bonus plus tier labels/thresholds/multipliers are included; referral, review, birthday, and complex cross-module benefits remain disabled until their prerequisites are explicitly enabled.
