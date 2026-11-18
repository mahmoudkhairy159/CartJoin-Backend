# Loyalty Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented and hardened (spec `060-loyalty`); remaining polish and verification work is tracked honestly in `specs/060-loyalty/tasks.md`. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Loyalty`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:user-api` (no vendor surface)
**Route files**: `admin-api.php`, `tenant-api.php`, `user-api.php` (`vendor-api.php` intentionally empty)
**Layering**: `Controller → ServiceInterface → Repository → Model`. Financial mutations route through `LoyaltyLedgerService`, the sole writer of posted balances.

Repositories are concrete, module-internal dependencies injected directly into
services. Existing reporting repositories are internal concrete dependencies. Order reward reconciliation uses an explicit repository contract bound in the module provider; controller-facing and producer-owned integration contracts remain module-owned.

## Responsibility

A tenant-safe rewards ledger built around immutable effective-dated program
versions, per-program accounts, expirable point lots, atomic checkout
reservations, item/vendor redemption allocations, compensating refund
entries, tier history, maker-checker adjustments, notifications,
reconciliation, and queued exports.

## Legacy contradiction resolved

The original six-requirement baseline assumed a native `enum('type', ...)`
transaction column, global `code` uniqueness, no versioning, immediate
debit at checkout, and bonus award on `OrderConfirmed`. The implemented
module supersedes all of these: see the migration set
`2026_08_05_000001…000010`. Award requires **physical delivery plus completed, unheld payment settlement**, redemption uses a **reservation** lifecycle, codes are unique
**per tenant**, and every historical financial decision references an
**immutable program version**.

## Scalar storage convention

Every persisted enum/closed-set field is a `TINYINT` column with a PHP
integer-backed enum whose first value is `1` (`0` is never a valid enum).
Every persisted Boolean is a `TINYINT` restricted to `0|1`. No native
database `ENUM` or Boolean column is used.

Points are signed integers. Loyalty-owned monetary persistence uses unsigned
integer minor units (`value_minor`, `restored_value_minor`, caps, and
qualifying spend). Decimal strings exist only at Cart, Order, Refund, Pricing,
and API boundaries and are converted without floating-point arithmetic.

### Canonical enum mapping

| Enum | Values |
|---|---|
| `LoyaltyProgramStatus` | 1=draft 2=scheduled 3=active 4=paused 5=winding_down 6=inactive |
| `LoyaltyProgramVersionStatus` | 1=draft 2=pending_approval 3=scheduled 4=active 5=retired |
| `LoyaltyAccountStatus` | 1=active 2=suspended 3=closed |
| `LoyaltyTransactionType` | 1=purchase_earn … 15=migration_debit (15 cases) |
| `LoyaltyLotStatus` | 1=available 2=reserved 3=consumed 4=expired 5=reversed |
| `LoyaltyReservationStatus` | 1=active 2=consumed 3=released 4=expired 5=split (parent of a multi-vendor checkout split; terminal, children are active) |
| `LoyaltyOrderRedemptionStatus` | 1=consumed 2=partially_restored 3=restored |
| `LoyaltyAdjustmentStatus` | 1=pending 2=approved 3=rejected 4=posted 5=cancelled |
| `LoyaltyRiskAlertStatus` | 1=open 2=investigating 3=resolved 4=dismissed |
| `LoyaltyExportStatus` | 1=queued 2=processing 3=completed 4=failed 5=expired |
| `LoyaltyNotificationDeliveryStatus` | 1=pending 2=sent 3=failed |
| `LoyaltyOutstandingPointsDisposition` | 1=redeem_during_wind_down 2=expire_at_published_deadline 3=migrate_to_replacement_program |

## Models

| Model | Table | Notes |
|---|---|---|
| `LoyaltyProgram` | `loyalty_programs` | lifecycle, currency, `current_rule_version_id`, `is_default` |
| `LoyaltyProgramVersion` | `loyalty_program_versions` | immutable complete rule snapshot; referenced by every ledger/lot/reservation |
| `LoyaltyTier` / `LoyaltyTierTranslation` | `loyalty_tiers` / `loyalty_tier_translations` | monotonic thresholds, rational multiplier |
| `LoyaltyAccount` | `loyalty_accounts` | `points_balance`, `reserved_points`, `qualifying_points`, `tier_id`, `lock_version` |
| `LoyaltyTransaction` | `loyalty_transactions` | append-only signed ledger; `balance_before`/`balance_after`; immutability enforced in `booted()` |
| `LoyaltyPointLot` | `loyalty_point_lots` | FIFO partial expiry/restoration |
| `LoyaltyRedemptionReservation` / `…Allocation` | `loyalty_redemption_reservations` / `loyalty_reservation_allocations` | cart hold lifecycle |
| `OrderLoyaltyRedemption` / `…Allocation` | `order_loyalty_redemptions` / `order_loyalty_redemption_allocations` | consumed redemption + item/vendor attribution |
| `LoyaltyTierHistory` | `loyalty_tier_histories` | append-only qualification transitions |
| `LoyaltyAdjustmentRequest` | `loyalty_adjustment_requests` | maker-checker |
| `LoyaltyExport`, `LoyaltyRiskAlert`, `LoyaltyAuditEvent`, `LoyaltyNotificationDelivery` | operational tables | exports, risk, durable audit, notification dedup |

## Services

`LoyaltyLedgerService` (sole writer), `LoyaltyAccountService`, `LoyaltyEarningService`,
`LoyaltyEligibilityService`, `LoyaltyRedemptionService`, `LoyaltyLotAllocationService`,
`LoyaltyRedemptionAllocationService`, `LoyaltyRefundService`, `LoyaltyProgramService`,
`LoyaltyAdjustmentService`, `LoyaltyExpiryService`, `LoyaltyTierEvaluationService`,
`LoyaltyNotificationService`, `LoyaltyReconciliationService`, `LoyaltyReportingService`,
`LoyaltyAuditService`.

All financial mutations wrap their complete invariant in one `DB::transaction(..., 3)` with account-then-lot locking.

### Earning and tier interaction

`earned_points = floor(floor(qualifying_spend × earn_num / earn_den) × tier_mult_num / tier_mult_den)`,
using the tier held at delivery time. Both the base points and the applied tier
multiplier are written to the transaction's `calculation_snapshot` so the award
stays reproducible.

Tier **qualification** deliberately accumulates pre-multiplier base points (and
subtracts `EARN_REVERSAL` entries within the window) so a tier's own multiplier
cannot ratchet an account into an ever-higher tier and refunded spend stops
qualifying. Qualification is re-evaluated immediately after an earning event and
after a refund clawback, in addition to the nightly `RecalculateLoyaltyTiersJob`.

### Lot-balance invariant

Every ledger debit reduces lot `remaining_points`: reservation consumption via
allocations, expiry via `LoyaltyExpiryService`, and refund clawback via
`LoyaltyLotAllocationService::debitLots()`. `ReconcileLoyaltyBalancesJob` asserts
three invariants per account — ledger sum vs `points_balance`, live lot remaining
vs positive balance, and `reserved_points` vs active reservation holds.

## Integration contracts (producer-owned)

- `LoyaltyCheckoutInterface` — consumed by Cart (preview/apply/remove), Invoice's `CheckoutService` (apply the authorized checkout adjustment; `attachOrder` for a single-vendor checkout, `attachOrders(tenantId, cartId, legs)` to split the cart reservation across N vendor orders by each order's loyalty value — largest-remainder points, FIFO-carved lot allocations, parent → `split`, account/lot `reserved_points` unchanged) and Order (consume/release per order).
- `LoyaltyEarningInterface` — consumed inside Order reward reconciliation after fresh qualification checks.
- `LoyaltyRefundInterface` — consumed inside Order reward reconciliation, with independent redemption restoration followed by cumulative net reward compensation.
- `LoyaltyAllocationInterface` — read-only allocations for SettlementPayout.

Consumer modules never touch Loyalty models directly. Cart resolves the
contract lazily via the container (`$this->container->make(...)`); Order
calls consume/release inside its confirmation/failure transactions.

## Consumed events

`OrderDelivered`, `PaymentSucceeded`, and `RefundSucceeded` synchronously retain one tenant/order reconciliation request. Actual earning/refund work is queued after commit. A late COD collection resumes the same purchase; no second delivery event is fabricated. Test evidence is sticky. Legacy queued listener instances use the same fresh-fact path.

## Published events

`PointsEarned`, `PointsReserved`, `PointsRedeemed`, `LoyaltyAllocationRecorded`,
plus the base `LoyaltyEvent`.

## Scheduled jobs

`ExpireLoyaltyReservationsJob` (5 min), `ExpireLoyaltyPointsJob` (hourly),
`NotifyExpiringPointsJob` (daily 06:00), `RecalculateLoyaltyTiersJob`
(daily 01:00), `ReconcileLoyaltyBalancesJob` (daily 02:30). All bounded,
idempotent, `withoutOverlapping()`, on named queues. `ReconcileTenantOrderRewards` fans out every five minutes to inspect tenant-scoped delivered/refunded purchases in 200-row batches. `ReconcileOrderRewards` runs on `critical`; unchanged failures stop at five attempts with sanitized error classes.

## API surface

- **User** `/api/user/v1/loyalty/{account,transactions,expiring-points}` + Cart `/api/user/v1/cart/loyalty-redemption/{preview,apply,destroy}`.
- **Tenant** `/api/tenant/v1/loyalty/{program,program/versions,program/wind-down,tiers,accounts,accounts/{id}/adjustments,adjustments,liability,reports/{aging,engagement},reconciliation,exports}`.
- **Admin** `/api/admin/v1/loyalty/{overview,reconciliation,risk-alerts}`.

ACL catalogs in `config/acl.php` (admin) and `config/tenant_acl.php` (tenant); no vendor ACL.

## Tests

`Modules/Loyalty/tests/{Feature,Unit}/` — schema, isolation, ledger, earning,
redemption (preview/lifecycle/concurrency), refund clawback, governance,
adjustments, expiry, notifications, reporting. Registered in `phpunit.xml`.

The suite is the required verification gate. It was not executed during the
2026-08-05 implementation review because repository policy requires explicit
user approval before running tests.

## Tenancy Ownership (Feature 077)

Loyalty programs, accounts, ledgers, lots, reservations, adjustments, exports, alerts, and audit records are immutable `T-FIN`; translations are `P→T`. Tier ownership is backfilled from its program before NOT NULL enforcement.

## Dispatch integration checkpoint (18 November 2026)

Order may consume reserved points when an eligible COD purchase is prepared for
handoff, without recording COD as paid. An ACTIVE reservation past its expiry is
rejected even if the expiry worker has not run. A new checkout's immutable
`loyalty_discount_total` must match consumed value; missing reservations cannot
silently fund a known discount. Captured reservations replay after expiry through
their existing redemption. Spend allocation and delivery reward seller identity
use `order_items.vendor_id`, including null store ownership, never the mutable
product seller. Late-paid COD and cumulative refund reward reconciliation now use the durable path below.

Multi-seller attachment now requires the leg values to equal the reservation's
value. A positive monetary discount cannot silently lose its reservation when
its point share rounds to zero. That checkout returns a localized 409 and rolls
back; the buyer can remove points or purchase seller groups separately. Supporting
sub-point monetary entitlements across independent refundable orders needs a
separate rounding/refund allocation policy and remains a tracked improvement.

## Order reward reconciliation (18 November 2026)

`loyalty_order_reconciliations` has one row per tenant/order with a composite ownership FK, sticky test marker, input/processed fingerprints, bounded attempts, due time, and an earning-decision marker. The new additive migration235300 was applied locally to MySQL and the named isolated preview without changes to producer counts/lifecycle. Run this migration before activating the new subscribers in other environments.

Qualification requires fresh paid/partially-refunded Order state, `settlement_completed_at`, no settlement review, actual delivery, registered active unblocked customer, non-test provenance, and an eligible program. Original `users.tenant_id` is first-signup attribution only. Loyalty remains per store. A no-program/excluded/zero-award decision is retained; changing later rules does not regrant it.

Gross award and all actual SUCCEEDED refunds are reconciled atomically. Restore each refund's consumed redemption allocations once, then recompute the cumulative retained reward from tax-inclusive refund amounts, actual producer-partitioned quantities and restored loyalty value. New awards snapshot paid item basis, Q spend, original rational earn/tier multipliers and base-before-tier floor order. Historical awards without a paid/rate snapshot use the explicitly labeled proportional purchased-line compatibility rule, not invented historical data. Fully refunded/returned purchases lose their first-order bonus exactly once; bonus-only first purchases cannot qualify again on another order.

Clawbacks preserve the original negative floor, tier qualification spend/base counters and account/lot/reservation invariants. Release only holds that cannot remain backed; offset negative debt before creating new spendable lots. Capped clawbacks or released holds retain restricted risk evidence without overwriting investigating assignments or generic reconciliation alerts.

Tenant endpoints (both require `loyalty.reconcile`):

- `GET /api/tenant/v1/loyalty/order-rewards`: at most50 failed work rows; order id, attempts, attention flag, next retry time and updated time only. No source hashes, exception details, customer data or financial evidence.
- `POST /api/tenant/v1/loyalty/order-rewards/{order}/retry`: 10–1000 character investigation reason; audit actor/reason/attempt reset, then queue fresh-fact work. Wrong-tenant404; no failed work409; no synchronous reward grant, settlement or delivery mutation. Duplicate operator retries cannot silently reset an already-reset work row.

Tenant UI: Customers → Loyalty → Loyalty reports → Order reward checks. Admin risk monitoring and customer balances/history remain on existing surfaces. Vendors have no loyalty retry surface.

See [financial/recovery rules and acceptance](../planning/25-order-reward-reconciliation.md) for the full decision record and verification scope.


### Canonical paid basis and protected obligations

New Checkout orders declare `pricing_snapshot_version=2`. Loyalty consumes the Order-owned `PaidOrderItemBasisInterface`: gross merchandise, tax, line/coupon discounts and loyalty funding come from validated frozen purchase components. New award snapshots use actual non-loyalty money/tender-paid basis; restored loyalty discount is not subtracted from that basis a second time. Refund line amounts are net plus `tax_amount`; both count toward gross money returned. Null/1 legacy snapshots retain the explicitly declared legacy contract; no historical price facts or awards are backfilled.

Positive qualifying spend that rounds to zero points retains a zero-point ledger snapshot and tier-spend qualification, without a spendable lot or earned-points notification; monetary refunds reverse its retained spend too.

Loyalty hold release/expiry obtains store/order locks before account/reservation locks, checks actual retained physical handoff, and rechecks attachment identity. Partial physical obligations (test included) retain attached holds; TTL expiry never renews capture authorization. Cart-only expiry remains unchanged. Clawback releases cart-only holds, preserves attached purchase backing, and records any constrained reversal. A capped reversal automatically suspends new redemptions with a system audit; customer available-points projection becomes0 while history stays readable. Existing valid attached obligations remain fundable. Authorized status-management operators can resume only after review; merely cancelling another purchase cannot unlock previously unreversed rewards.
