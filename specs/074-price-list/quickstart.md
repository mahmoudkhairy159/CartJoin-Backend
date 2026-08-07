# Quickstart: Verifying the PriceList Implementation (Replanned 2026-08-07)

> Validation scenarios. Implementation detail lives in `tasks.md`. Tests are
> written under `Modules/PriceList/Tests/Feature/` but **not executed** per
> `AGENTS.md` (owner confirmation required to run the suite).

## Setup

```bash
git checkout 074-price-list
php artisan module:migrate-fresh-ordered   # only if owner-approved
# Seed a tenant, a user, a currency (code 'USD'), and a product variant via tinker/factories
```

## REQ-074-001/002/003 — Group-scoped, min-quantity-gated resolution

```bash
php artisan tinker
>>> $tenantId = 1; $currency = 'USD';
# 1. Tenant admin creates a Wholesale group and adds user 42 to it (via the API or directly).
>>> $group = \Modules\PriceList\App\Models\UserGroup::create([
...     'tenant_id' => $tenantId, 'name' => 'Wholesale', 'is_default' => 0,
... ]);
>>> DB::table('user_group_members')->insert(['user_group_id' => $group->id, 'user_id' => 42]);

# 2. Create an active, in-window price list on USD targeting the group.
>>> $list = \Modules\PriceList\App\Models\PriceList::create([
...     'tenant_id' => $tenantId, 'user_group_id' => $group->id,
...     'name' => 'Wholesale Prices', 'currency_id' => DB::table('currencies')->where('code','USD')->value('id'),
...     'is_active' => 1, 'valid_from' => now()->subDay(), 'valid_to' => now()->addWeek(),
... ]);
>>> DB::table('price_list_items')->insert([
...     'price_list_id' => $list->id, 'variant_id' => 7, 'price' => 8.00, 'min_quantity' => 10,
... ]);

>>> $resolver = app(\Modules\PriceList\App\Contracts\PriceListResolverInterface::class);

# Member, qty 5  -> null (below min_quantity)            [REQ-074-003]
>>> $resolver->resolve(7, $tenantId, $currency, userId: 42, quantity: 5, evaluatedAt: now());
# => null

# Member, qty 10 -> "8.00"                               [REQ-074-001/002/003]
>>> $resolver->resolve(7, $tenantId, $currency, userId: 42, quantity: 10, evaluatedAt: now());
# => PriceListPrice(price: "8.00", priceListId: ...)

# Non-member, qty 10 -> null (no group match)            [REQ-074-002]
>>> $resolver->resolve(7, $tenantId, $currency, userId: 999, quantity: 10, evaluatedAt: now());
# => null

# Currency mismatch (EUR context) -> null                [REQ-074-001]
>>> $resolver->resolve(7, $tenantId, 'EUR', userId: 42, quantity: 10, evaluatedAt: now());
# => null
```

## REQ-074-004 — Expiry drops out immediately

```bash
php artisan tinker
>>> $list->update(['valid_to' => now()->subDay()]);
>>> $resolver->resolve(7, $tenantId, $currency, userId: 42, quantity: 10, evaluatedAt: now());
# => null — the expired list no longer applies.
```

## REQ-074-005 — No segment leakage

The resolver returns a `PriceListPrice` DTO consumed only inside
`BasePriceStage`. Confirm no client-facing resolved-price response carries a
list/group identifier:

```bash
curl /api/user/v1/products/7/price-quote?quantity=10 -H "Authorization: Bearer <user-42-jwt>"
# Expect: { data: { ... money fields only ... } } — no price_list_id / user_group_id / list name.
```

## REQ-074-006/007 — CRUD surfaces (tenant admin)

```bash
TOKEN=<tenant-admin-jwt>
# Create a user group
curl -X POST /api/tenant/v1/user-groups -H "Authorization: Bearer $TOKEN" \
  -d '{"name":"Wholesale"}'
# Add members
curl -X POST /api/tenant/v1/user-groups/{groupId}/members -H "Authorization: Bearer $TOKEN" \
  -d '{"user_ids":[42,43]}'
# Create a price list
curl -X POST /api/tenant/v1/price-lists -H "Authorization: Bearer $TOKEN" \
  -d '{"name":"Wholesale Prices","user_group_id":{groupId},"currency_id":1,"valid_from":"2026-01-01","valid_to":"2026-12-31"}'
# Bulk upsert items
curl -X POST /api/tenant/v1/price-lists/{listId}/items -H "Authorization: Bearer $TOKEN" \
  -d '{"items":[{"variant_id":7,"price":8.00,"min_quantity":10},{"variant_id":8,"price":12.00}]}'
# Cross-tenant access -> 404 (not 403)
curl -X GET /api/tenant/v1/user-groups/{otherTenantGroupId} -H "Authorization: Bearer $TOKEN"
# Expect: 404
```

## Regression check

```bash
php artisan test Modules/PriceList/Tests/Feature/    # only if owner-approved
php artisan test Modules/Pricing/Tests/              # confirms 5-stage pipeline still passes
```
