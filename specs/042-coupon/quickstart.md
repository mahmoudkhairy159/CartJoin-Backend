# Quickstart: Verifying the Coupon Module Implementation

## Scenario 1: CRUD and per-tenant uniqueness

1. As a Tenant Admin, create a coupon with code `SAVE10` — expect success.
2. As a different tenant's admin, create a coupon with the same code `SAVE10` — expect success (per-tenant uniqueness, not global).
3. As the same Tenant Admin, create another coupon with code `SAVE10` — expect a 422 validation error.

## Scenario 2: Discount types

1. Apply a 10%-off coupon capped at $20 to a $300 cart — expect a $20 discount, not $30.
2. Apply a $15-fixed coupon to a $10 cart — expect the discount capped at $10 (never negative total).
3. Apply a free-shipping coupon — expect shipping zeroed, product subtotal untouched.

## Scenario 3: Eligibility rejection reasons

1. Apply an expired coupon — expect `reasonCode: expired`.
2. Apply a coupon below its minimum order value — expect `reasonCode: below_minimum_order`.
3. Apply a coupon at its global usage cap — expect `reasonCode: usage_limit_reached`.
4. Apply a coupon a user has already redeemed up to their per-user cap — expect `reasonCode: per_user_limit_reached`.

## Scenario 4: Stacking

1. Apply two stackable coupons to the same cart — expect both discounts summed (each still respecting its own cap, total never exceeding cart subtotal).
2. Apply a non-stackable coupon alongside another active discount — expect `reasonCode: not_stackable`.

## Scenario 5: Redemption lifecycle

1. Place an order with a coupon applied — expect a `pending` redemption record and `used_count` incremented.
2. Confirm payment — expect the redemption to move to `confirmed`.
3. Cancel/fail payment on a different order using the same coupon — expect the redemption to move to `released` and `used_count` reverted.

## Scenario 6: Cross-module contract

1. Confirm `Modules/Pricing/App/Services/Stages/CouponStage.php` imports no `Modules\Coupon\App\Models\*` class.
2. Run `Modules/Pricing/tests` — confirm no regression in coupon-stage price resolution.
