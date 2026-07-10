# Quickstart: Verifying the Currency Audit Fix

## REQ-056-001/002 — Cart resolves currency via the service contract

```bash
grep -n "Modules\\\\Currency\\\\App\\\\Models\\\\Currency" Modules/Cart/App/Services/CartService.php
# Expect: no match — CartService no longer references the Currency model directly.
```

```bash
php artisan tinker
>>> app(\Modules\Currency\App\Contracts\CurrencyServiceInterface::class)->findDefault('USD');
# Expect: the USD currency row if it exists, else the first currency row.

>>> app(\Modules\Currency\App\Contracts\CurrencyServiceInterface::class)->findDefault('NONEXISTENT_CODE');
# Expect: the first currency row (fallback), not an exception.
```

```bash
# Create a cart and confirm it resolves the expected default currency
curl -X POST /api/user/v1/cart/items -H "Authorization: Bearer <user-jwt>" \
  -d '{"variant_id": <any-variant-id>, "quantity": 1}'
# Expect: 200/201 — cart's currency_id matches the pre-fix behavior exactly.
```

## REQ-056-003 — Documentation corrected

```bash
grep -n "still planned" documentation/modules/currency.md
# Expect: Cart no longer appears in this list.
```

## Regression check

```bash
php artisan test Modules/Currency/tests/Feature/
php artisan test Modules/Cart/tests/Feature/
# Confirm Currency's own CRUD suite and Cart's existing cart-creation tests are unaffected.
```
