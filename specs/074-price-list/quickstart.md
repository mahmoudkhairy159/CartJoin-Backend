# Quickstart: Verifying the PriceList Implementation

## REQ-074-001/002 — Group-scoped resolution

```bash
curl -X POST /api/tenant/v1/user-groups -H "Authorization: Bearer <tenant-admin-jwt>" \
  -d '{"name": "Wholesale"}'
curl -X POST /api/tenant/v1/user-groups/{groupId}/members -H "Authorization: Bearer <tenant-admin-jwt>" \
  -d '{"user_ids": [42]}'
curl -X POST /api/tenant/v1/price-lists -H "Authorization: Bearer <tenant-admin-jwt>" \
  -d '{"name": "Wholesale Prices", "user_group_id": "{groupId}", "currency_id": 1, "valid_from": "2026-01-01", "valid_to": "2026-12-31"}'
curl -X POST /api/tenant/v1/price-lists/{listId}/items -H "Authorization: Bearer <tenant-admin-jwt>" \
  -d '{"items": [{"variant_id": 7, "price": 8.00, "min_quantity": 10}]}'

php artisan tinker
>>> app(\Modules\PriceList\App\Contracts\PriceListServiceInterface::class)->resolvePrice(7, 42, $tenantId, 5);
>>> // Expect: null (below min_quantity)
>>> app(\Modules\PriceList\App\Contracts\PriceListServiceInterface::class)->resolvePrice(7, 42, $tenantId, 10);
>>> // Expect: "8.00"
>>> app(\Modules\PriceList\App\Contracts\PriceListServiceInterface::class)->resolvePrice(7, 999, $tenantId, 10);
>>> // Expect: null (user 999 not in the wholesale group)
```

## REQ-074-002 — Expiry drops out immediately

```bash
php artisan tinker
>>> \Modules\PriceList\App\Models\PriceList::find($listId)->update(['valid_to' => now()->subDay()]);
>>> app(\Modules\PriceList\App\Contracts\PriceListServiceInterface::class)->resolvePrice(7, 42, $tenantId, 10);
>>> // Expect: null — the expired list no longer applies.
```

## REQ-074-004 — No segment leakage

```bash
curl /api/user/v1/products/7/price -H "Authorization: Bearer <user-42-jwt>"
# Expect: a plain resolved price; response contains no price_list_id, user_group_id, or list name.
```

## Regression check

```bash
php artisan test Modules/PriceList/tests/Feature/
php artisan test Modules/Pricing/tests/Feature/
```
