# Quickstart: Verifying the Shipping Audit Fixes

## REQ-047-001 — Vendor tenant context actually resolves

```bash
curl /api/vendor/v1/shipments \
  -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 3"
# Expect: results scoped to tenant 3's shipments for this vendor —
# NOT an empty/wrong result set caused by tenant_id resolving to 0.
```

```bash
php artisan tinker
>>> app(App\Traits\ResolvesTenantContext::class); // trait, illustrative only
# Practically: log or dd() resolvedTenantId() during a real vendor-guard
# request and confirm it equals the X-Tenant-Id header value, not 0.
```

## REQ-047-002 — Unapproved vendor blocked

```bash
# Seed a tenant_vendors row with status != 'approved' for this vendor/tenant,
# where the vendor still has historical order items there.
curl -X POST /api/vendor/v1/shipments \
  -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 3" \
  -H "Content-Type: application/json" -d '{"order_id": <owned-order-id>}'
# Expect: 404, not 201 — even though the vendor genuinely owns order items there.
```

## REQ-047-003 — Strict types

```bash
grep -L "declare(strict_types=1);" Modules/Shipping/App/Providers/*.php
# Expect: empty output
```

## Regression check — shared trait change

```bash
php artisan test Modules/Shipping/tests/Feature/
php artisan test Modules/Brand/tests/ Modules/Product/tests/ Modules/Pricing/tests/ Modules/Banner/tests/ 2>&1 | tail -30
# Confirm no existing test in these four modules breaks after the
# ResolvesTenantContext change (their tenant-api/user-api/admin-api paths
# through the trait are untouched; only the vendor-api branch changed).
```
