# Quickstart: Verifying the Tax Audit Fixes

## REQ-054-001 — Tenant-scoped code uniqueness

```bash
# Tenant A creates a VAT code
curl -X POST /api/tenant/v1/taxes -H "Authorization: Bearer <tenant-a-admin-jwt>" \
  -d '{"code": "VAT", "rate": 15.0000, "name": {"en": "VAT"}}'
# Expect: 201

# Tenant B creates a VAT code too
curl -X POST /api/tenant/v1/taxes -H "Authorization: Bearer <tenant-b-admin-jwt>" \
  -d '{"code": "VAT", "rate": 20.0000, "name": {"en": "VAT"}}'
# Expect: 201 — previously would have failed with a unique-constraint violation.

# Tenant A attempts a second VAT code
curl -X POST /api/tenant/v1/taxes -H "Authorization: Bearer <tenant-a-admin-jwt>" \
  -d '{"code": "VAT", "rate": 5.0000, "name": {"en": "VAT 2"}}'
# Expect: 422 — still rejected, now for the correct (per-tenant) reason.
```

## REQ-054-002/003 — Resolver contract wired into Pricing

```bash
php artisan tinker
>>> app(\Modules\Tax\App\Contracts\TaxResolverInterface::class)->resolveRate($tenantId);
# Expect: the active tax rate string for that tenant, or null.
```

```bash
grep -n "Modules\\\\Tax\\\\App\\\\Models\\\\Tax" Modules/Pricing/App/Services/Stages/TaxStage.php
# Expect: no match — TaxStage no longer references the Tax model directly.
```

## REQ-054-004 — `tax_class_id` no longer crashes

```bash
# Manually set a product's tax_class_id (simulating a future feature writing to it)
php artisan tinker
>>> \Modules\Product\App\Models\Product::first()->update(['tax_class_id' => 999]);

# Add that product to a cart and recalculate
curl -X POST /api/user/v1/cart/items -H "Authorization: Bearer <user-jwt>" \
  -d '{"variant_id": <variant-of-that-product>, "quantity": 1}'
# Expect: 200/201 — cart recalculates successfully; previously this would
# throw a database error ("Unknown column 'tax_class_id'").
```

## Regression check

```bash
php artisan test Modules/Tax/tests/Feature/
php artisan test Modules/Pricing/tests/Feature/
# Confirm Tax's own CRUD suite and Pricing's existing pipeline tests are unaffected.
```
