# Quickstart: Verifying the Promotion Implementation

## REQ-046-001/002 — Tenant CRUD and activation overlap

```bash
curl -X POST /api/tenant/v1/promotions \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"name":"10% off Electronics","type":"category_discount","priority":10,
       "starts_at":"2026-08-01T00:00:00Z","ends_at":"2026-08-31T23:59:59Z",
       "is_stackable": false,
       "rules":[{"condition_type":"category_in_cart","payload_json":{"category_id":5}}],
       "rewards":[{"reward_type":"percentage","payload_json":{"value":10}}]}'
# Expect: 201, status "draft"

curl -X POST /api/tenant/v1/promotions/<id>/activate -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect: 200, status "active"

# Now attempt to activate a second, overlapping, same-priority, non-stackable promotion
curl -X POST /api/tenant/v1/promotions/<id2>/activate -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect: 422, error names the conflicting promotion
```

## REQ-046-003/004 — Resolver correctness and the status-bug fix

```bash
php artisan tinker
>>> $ctx = new Modules\Promotion\App\DTOs\PromotionCartContext(tenantId: 1, productId: 42, cartSubtotal: '150.00', evaluatedAt: now());
>>> app(Modules\Promotion\App\Contracts\PromotionResolverInterface::class)->resolve($ctx);
# Expect: applied = true for the active, in-window, targeted promotion above —
# NOT the false-positive "draft matches" behavior of the old status=true bug.
```

```bash
grep -rn "Promotion::\|PromotionRule::\|PromotionReward::" Modules/Pricing/App/Services/Stages/PromotionStage.php
# Expect: empty output — the stage no longer imports Promotion's Eloquent models directly.
```

## REQ-046-005 — Stacking is real

```bash
php artisan tinker
>>> Modules\Promotion\App\Models\Promotion::find(<id>)->is_stackable;
# Expect: the value actually set at creation (false, per the example above),
# not a hardcoded true regardless of input.
```

## REQ-046-006 — Redemption written on order confirmation

```bash
# After a checkout flow that applied the promotion above completes:
php artisan tinker
>>> Modules\Promotion\App\Models\PromotionRedemption::where('promotion_id', <id>)->latest()->first();
# Expect: a row exists with the correct tenant_id, user_id, order_id, and discount_amount.
```

## Regression check

```bash
php artisan test Modules/Promotion/tests/Feature/
php artisan test Modules/Pricing/tests/Feature/  # confirm PromotionStage refactor doesn't regress Pricing's own suite
```
