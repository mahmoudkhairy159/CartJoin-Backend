# Quickstart: Verifying the Cart Audit Fixes

## REQ-045-001 — Missing tenant header no longer crashes

```bash
# Missing X-Tenant-Id on any of the 4 previously-unguarded actions should
# return a clean 422, not a 500
curl -X POST /api/user/v1/cart/items \
  -H "Authorization: Bearer <user-jwt>" -H "Content-Type: application/json" \
  -d '{"variant_id": 1, "quantity": 1}'
# Expect: 422 {"success": false, "statusCode": 422, ...} — NOT a raw 500 stack trace
```

Repeat for `POST /api/user/v1/cart/coupon`, `DELETE /api/user/v1/cart/coupon`,
and `POST /api/user/v1/cart/shipping-estimate`.

## REQ-045-002 — Cross-tenant variant rejected

```bash
curl -X POST /api/user/v1/cart/items \
  -H "Authorization: Bearer <user-jwt>" -H "X-Tenant-Id: 1" \
  -H "Content-Type: application/json" \
  -d '{"variant_id": <variant-id-owned-by-tenant-2>, "quantity": 1}'
# Expect: 404, not 200/201 and not 422
```

```bash
# Legacy cart line referencing a cross-tenant variant is still listed,
# flagged with an issue, and blocked from checkout
curl /api/user/v1/cart -H "Authorization: Bearer <user-jwt>" -H "X-Tenant-Id: 1"
# Expect: item present, issues[] includes a cross-tenant-class code
```

## REQ-045-003 — Insufficient-stock blocks checkout, never auto-adjusts

```bash
# Seed a variant with available stock < cart line quantity, then:
curl /api/user/v1/cart -H "Authorization: Bearer <user-jwt>" -H "X-Tenant-Id: 1"
# Expect: the line's quantity is UNCHANGED from what was requested;
# issues[] includes "insufficient-stock"
```

## REQ-045-004 — max_items enforced

```bash
# Add cart.max_items (default 50) distinct variants, then attempt one more
curl -X POST /api/user/v1/cart/items \
  -H "Authorization: Bearer <user-jwt>" -H "X-Tenant-Id: 1" \
  -H "Content-Type: application/json" \
  -d '{"variant_id": <a 51st distinct variant>, "quantity": 1}'
# Expect: 422, cart still has exactly max_items lines
```

## REQ-045-005 — Strict types

```bash
grep -L "declare(strict_types=1);" Modules/Cart/App/Providers/*.php
# Expect: empty output (all 3 Provider files now declare strict types)
```

## Regression check — existing correct behavior untouched

```bash
php artisan test Modules/Cart/Tests/Feature/CartControllerTest.php
# Server-side price recalculation, lazy expiry-reset, coupon apply/remove,
# and positive-stock quantity clamping must all still pass unchanged.
```

## Guest purchase recovery

Run `php vendor/bin/phpunit Modules/Cart/Tests/Feature/GuestShoppingTest.php`. If account promotion fails, the guest session and receipt remain accessible, no membership is created, and the same unexpired proof can be retried. A successful single-purchase claim creates the membership and revokes guest access. Incorrect codes still count toward the attempt limit.
