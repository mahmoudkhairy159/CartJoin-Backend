# Quickstart: Verifying the RecommendationEngine Implementation

## REQ-070-001/005 — Public related products with serve-time re-validation

```bash
curl /api/user/v1/products/42/related
# Expect: 200, no Authorization header needed.

# Mark the top result out of stock, then re-request
php artisan tinker
>>> \Modules\Product\App\Models\ProductVariant::where('product_id', $topResultId)->update(['stock' => 0]);
curl /api/user/v1/products/42/related
# Expect: that product no longer appears, even though its precomputed row still exists.
```

## REQ-070-002 — Recently viewed

```bash
curl /api/user/v1/products/42/related -H "X-Session-Id: abc"  # simulates a product view
curl /api/user/v1/recommendations/recently-viewed -H "X-Session-Id: abc"
# Expect: product 42 appears; viewing it again doesn't duplicate the entry.
```

## REQ-070-003 — Tenant curation overrides scoring

```bash
curl -X PUT /api/tenant/v1/recommendations/exclusions -H "Authorization: Bearer <tenant-admin-jwt>" \
  -d '{"product_id": 99, "scope": "similar"}'
curl /api/user/v1/products/42/related
# Expect: product 99 never appears in the related-products response.
```

## REQ-070-004 — Not-yet-available types

```bash
curl /api/user/v1/products/42/frequently-bought-together
# Expect: {"available": false, "reason": "not_yet_implemented"} — not a 404, not fabricated data.
```

## Regression check

```bash
php artisan test Modules/RecommendationEngine/tests/Feature/
```
