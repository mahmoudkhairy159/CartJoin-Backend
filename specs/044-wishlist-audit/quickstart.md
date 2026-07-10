# Quickstart: Verifying the Wishlist Audit Fixes

## REQ-044-001 — Missing tenant header no longer crashes

```bash
# Missing X-Tenant-Id on a mutating action should return a clean 422, not a 500
curl -X POST /api/user/v1/wishlist/items \
  -H "Authorization: Bearer <user-jwt>" \
  -H "Content-Type: application/json" \
  -d '{"variant_id": 1}'
# Expect: 422 {"success": false, "statusCode": 422, ...} — NOT a raw 500 stack trace
```

Repeat for `DELETE /api/user/v1/wishlist/items/{variantId}` and
`POST /api/user/v1/wishlist/items/{variantId}/move-to-cart`.

## REQ-044-002 — Cross-tenant variant rejected

```bash
# variant_id belongs to a product owned by a different tenant than X-Tenant-Id
curl -X POST /api/user/v1/wishlist/items \
  -H "Authorization: Bearer <user-jwt>" \
  -H "X-Tenant-Id: 1" \
  -H "Content-Type: application/json" \
  -d '{"variant_id": <variant-id-owned-by-tenant-2>}'
# Expect: 404 (treated as "variant not found"), not 200/201 and not 422
```

```bash
# Legacy wishlist item that references a cross-tenant variant is still listed,
# badged unavailable, and cannot be moved to cart
curl /api/user/v1/wishlist -H "Authorization: Bearer <user-jwt>" -H "X-Tenant-Id: 1"
# Expect: item present in the response, availability flag false

curl -X POST /api/user/v1/wishlist/items/<that-variant-id>/move-to-cart \
  -H "Authorization: Bearer <user-jwt>" -H "X-Tenant-Id: 1"
# Expect: 422 "unavailable" — not moved into the cart
```

## REQ-044-003 — Strict types

```bash
grep -L "declare(strict_types=1);" Modules/Wishlist/App/Providers/*.php
# Expect: empty output (all 3 Provider files now declare strict types)
```

## Regression check — existing correct behavior untouched

```bash
php artisan test Modules/Wishlist/tests/Feature/WishlistControllerTest.php
# Idempotent add (200 vs 201), item-cap enforcement, and move-to-cart happy path
# must all still pass unchanged.
```
