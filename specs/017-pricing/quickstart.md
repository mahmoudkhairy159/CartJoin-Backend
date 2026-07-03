# Quickstart — Pricing Module (Feature 017)

> Phase 1 output. Runnable validation scenarios that prove the feature works
> end-to-end. Implementation details live in `tasks.md`.

## Prerequisites

- PHP 8.2+ with bcmath extension enabled (`php -m | grep bcmath`).
- `composer install` already run; project DB configured (SQLite in-memory for
  tests, MySQL locally).
- Modules enabled in `modules_statuses.json` — `Pricing`, `Product`, `Tenant`,
  `Tax`, `Currency`, `PriceList`, `FlashSale`, `Promotion`, `Coupon`,
  `VendorAdmin`, `Vendor` all `true` (verified as of 2026-07-03).

## Setup

```bash
# 1. Apply the rewritten migration (Decision #3)
php artisan migrate --graceful

# 2. Seed tenant + product + variant fixtures
php artisan db:seed --class=Modules\\Pricing\\Database\\Seeders\\PricingDatabaseSeeder

# 3. (optional) seed a flash sale / coupon for stage testing
php artisan db:seed
```

## Validation scenarios

### S1. Pipeline ordering (property-based unit test)

```bash
php artisan test Modules/Pricing/tests/Unit/PriceResolverOrderingTest.php
```

Expected: a PHPUnit data provider iterates combinations of
(active flash sale, active promotion, valid coupon) and asserts the source
metadata records the expected winning rule, and that
`gross_after = base − max(flash, price_list)` then compounds promotion and
coupon per the stacking matrix (research.md R4).

### S2. Tenant isolation (feature test)

```bash
phpartisan test --filter=PricingTenantIsolationTest
```

Steps:
1. Create a `ProductPrice` for variant V belonging to tenant A.
2. Authenticate as tenant B's admin.
3. `GET /api/tenant/v1/product-prices/{id}` → assert **404** (not 403).

### S3. Vendor dual-scoping (feature test)

```bash
php artisan test --filter=PricingVendorScopeTest
```

Steps:
1. Approve vendor X on tenant T (`tenant_vendors.approved = 1`).
2. Authenticate as vendor X's admin on tenant T.
3. `POST /api/vendor/v1/product-prices` with a variant owned by X → 201.
4. Repeat for a variant owned by vendor Y → assert **404**.
5. Authenticate as vendor Y → `GET /api/vendor/v1/product-prices/{id}` on
   X's row → **404**.

### S4. Display vs Cart quote

```bash
php artisan test --filter=PriceQuoteControllerTest
```

Steps:
1. Hit `GET /api/user/v1/products/{variant}/price-quote` as guest → response
   contains `resolved_for: "display"`, `tax: "0.00"`, `coupon: null`.
2. Authenticate as a user with a valid coupon code → response contains
   `resolved_for: "cart"`, non-zero `tax`, populated `source.coupon`.

### S5. Immutability snapshot

```bash
php artisan test --filter=PriceQuoteSnapshotTest
```

Steps:
1. `PriceResolver::forCart(...)` → capture `snapshot()` array.
2. Mutate the underlying `product_prices.price`.
3. Re-call `snapshot()` on the **original** PriceQuote instance → unchanged
   (readonly VO). Persist the first snapshot into a fake order_items row and
   assert a later `forCart` call on the new price does not alter the stored
   row.

### S6. Cache behavior

```bash
php artisan test --filter=PriceResolverCacheTest
```

Steps:
1. Call `forDisplay(ctx, V)` twice → second call served from cache (use
   `Cache::has('price:display:{tenant}:{variant}:...')`).
2. Write a new `product_prices` row for V → cache entry for that variant
   cleared → next `forDisplay` recomputes.

## Manual smoke (local)

```bash
composer serve  # or: php artisan serve
# Tenant token:
TOKEN_T=$(php artisan tinker --execute="echo Modules\TenantAdmin\App\Models\TenantAdmin::find(1)->createToken('t')->accessToken;")
curl -H "Authorization: Bearer $TOKEN_T" \
     -H "Accept: application/json" \
     http://localhost:8000/api/tenant/v1/product-prices
```

## Done criteria (per spec Success Criteria)

- [ ] S1–S6 green.
- [ ] No `float` / `* 0.` arithmetic in `Modules/Pricing` (grep guard).
- [ ] `php artisan test` full suite passes.
- [ ] `./vendor/bin/pint` clean on touched files.
- [ ] Constitution Check (plan.md) still PASS post-implementation.
