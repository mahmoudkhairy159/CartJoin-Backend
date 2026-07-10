# Quickstart: Verifying the Loyalty Implementation

## REQ-060-001 — Tenant-scoped program code

```bash
curl -X POST /api/tenant/v1/loyalty/program -H "Authorization: Bearer <tenant-a-admin-jwt>" \
  -d '{"code": "DEFAULT", "points_per_currency_unit": 1}'
curl -X POST /api/tenant/v1/loyalty/program -H "Authorization: Bearer <tenant-b-admin-jwt>" \
  -d '{"code": "DEFAULT", "points_per_currency_unit": 2}'
# Expect: both succeed — previously the second would have failed on a global unique constraint.
```

## REQ-060-003 — Delivery-triggered earning with clawback

```bash
php artisan tinker
>>> $svc = app(\Modules\Loyalty\App\Contracts\LoyaltyServiceInterface::class);
>>> $svc->awardPoints($account, 100, 'earn', $order); // called at delivery
>>> $svc->revokePoints($account, 50, $refund); // 50% refund
>>> $account->fresh()->points_balance; // should reflect the net 50 points
```

## REQ-060-004 — Atomic redemption

```bash
curl -X POST /api/user/v1/cart/loyalty-points -H "Authorization: Bearer <user-jwt>" \
  -d '{"points_to_redeem": 1000000}'
# For an account with insufficient balance: expect a specific rejection reason.
```

## REQ-060-005 — Cart checkout preview

```bash
curl -X POST /api/user/v1/cart/loyalty-points -H "Authorization: Bearer <user-jwt>" \
  -d '{"points_to_redeem": 100}'
# Expect: cart's grand_total reduced by 100 * currency_per_point_redemption,
# capped at max_redemption_percentage. Zero loyalty_transactions rows written.
```

## Regression check

```bash
php artisan test Modules/Loyalty/tests/Feature/
php artisan test Modules/Pricing/tests/Feature/
```
