# Quickstart: Validate the Loyalty Program

This is an implementation-phase validation guide. It does not authorize running tests during specification/planning. Use seeded Tenant A/Tenant B, an authenticated customer in each tenant, tenant/admin tokens, a currency, eligible products/vendors, a cart, and delivered/refundable orders.

## 0. Enum and Boolean schema convention

1. Inspect every Loyalty migration/schema column that represents a status, type, policy, metric, reason, severity, or other closed set; each is `TINYINT`, and the corresponding PHP backed enum begins at integer value `1`.
2. Confirm enum value `0`, unknown positive values, strings not mapped by the request contract, and negative values are rejected.
3. Inspect every persisted flag/toggle; each is `TINYINT`, accepts only `0` and `1`, and has a PHP Boolean cast where appropriate.
4. Confirm no Loyalty migration introduces a native database `ENUM` or Boolean column.
5. Verify the legacy string `loyalty_transactions.type` values migrate to the canonical positive integer mapping and roll back explicitly.

## 1. Program versioning and tenant isolation

1. Create program code `DEFAULT` for Tenant A and Tenant B; both succeed.
2. Attempt a second `DEFAULT` in Tenant A; validation rejects it.
3. Activate Tenant A version 1, deliver an eligible item, then activate version 2 with a different ratio.
4. Verify the old transaction references version 1 and new activity references version 2.
5. Request Tenant A program/account/version IDs using Tenant B credentials; every inaccessible resource returns `404`.

## 2. Delivery earning and duplicate protection

1. Confirm/place an order without delivery; points remain unchanged.
2. Deliver one of several order items; only its eligible spend earns points and creates one credit plus one lot.
3. Replay the same delivery event; transaction, lot, balance, and notification counts remain unchanged.
4. Deliver the remaining item; it earns independently.
5. Confirm loyalty-funded value is excluded from qualifying spend and rule/version inputs reproduce the award exactly.

## 3. Preview and atomic reservation

```http
POST /api/user/v1/cart/loyalty-redemption/preview
{ "points_requested": 800 }
```

Verify the response includes requested/applicable points, value, cap reason, expiry impact, policy checksum, and payable remainder, while ledger/reservation counts remain unchanged.

Then concurrently call:

```http
PUT /api/user/v1/cart/loyalty-redemption
{ "points_requested": 800, "idempotency_key": "cart-1-apply-1", "policy_checksum": "..." }
```

from two carts against a 1,000-point account. At most 1,000 points become reserved. The account, lots, and reservation allocations reconcile.

## 4. Reservation terminal states

1. Confirm an order with an active reservation; one redemption debit and order/item/vendor allocation are created.
2. Replay confirmation; no duplicate debit/allocation appears.
3. Apply points to another cart, then remove/cancel/fail it; the reservation releases and no debit posts.
4. Race expiry against confirmation; exactly one outcome is terminal (`consumed` or `expired`), never both.

## 5. Partial refund and refund-after-spend

1. Use a consumed redemption and earned points from a two-item/two-vendor order.
2. Successfully refund one item only.
3. Verify only that item's redemption share is restored and earned share reversed, linked to original entries.
4. Replay `RefundSucceeded`; no duplicate compensations occur.
5. Spend earned points before refund, then refund enough to exceed availability; balance stops at the configured negative floor, redemption is blocked, a risk alert exists, and later earning offsets debt first.

## 6. FIFO lots, expiry, and restoration grace

1. Create three lots: earliest expiry, later expiry, and non-expiring.
2. Reserve/redeem a partial amount and verify allocation order is earliest expiry then oldest creation.
3. Run expiry before due time; nothing changes.
4. Run at/after due time twice; only remaining unreserved points expire once.
5. Restore points whose original expiry passed; verify the configured minimum grace rule and version reference.

## 7. Tiers and manual adjustments

1. Configure translated, monotonic tiers and reject overlapping thresholds.
2. Cross a threshold through qualifying delivered activity; record one tier history entry and notification.
3. Redeem points; tier remains based on qualifying activity, not spendable balance.
4. Submit a below-threshold adjustment; it posts once with reason/audit data.
5. Submit an above-threshold adjustment; maker cannot self-approve; a different authorized checker with step-up verification posts it exactly once.

## 8. Reporting, reconciliation, and export safety

1. Request liability/aging/engagement reports and independently sum ledger/lots for the same cut-off; values match by currency/version.
2. Introduce a controlled projection mismatch; reconciliation records an alert without modifying ledger history.
3. Request a large export; API returns queued metadata immediately.
4. Verify tenant is present in the storage path, download authorization is rechecked, and formula-leading text is neutralized.
5. Attempt Tenant B access to Tenant A export; receive `404`.

## 9. Suggested targeted test commands (run only with user approval)

```bash
php artisan test Modules/Loyalty/tests/Unit
php artisan test Modules/Loyalty/tests/Feature
php artisan test --filter=LoyaltyReservationConcurrencyTest
php artisan test Modules/Cart/tests/Feature
php artisan test Modules/Order/tests/Feature
php artisan test Modules/Refund/tests/Feature
```

Use a MySQL-backed integration environment for the true concurrent row-lock scenario; SQLite coverage validates deterministic service behavior but not MySQL lock semantics.

## Expected completion signal

- Tenant isolation and ownership checks pass on every surface.
- All duplicate/retry scenarios produce zero duplicate value.
- Account projections reconcile to ledger/lots/reservations.
- Partial delivery/refund/vendor allocations sum exactly.
- Scheduled jobs and notifications are idempotent and tenant-timezone aware.
- No financial row is edited/deleted after posting.
