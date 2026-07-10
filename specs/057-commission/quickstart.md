# Quickstart: Verifying the Commission Implementation

## REQ-057-001 — Rate resolution

```bash
curl "/api/tenant/v1/commissions/preview?vendor_id=7&category_id=3&amount=100" \
  -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect: the effective rate and which source resolved it (vendor rule id,
# tenant-default rule id, tenant_vendors.commission_percentage, or platform default).
```

## REQ-057-002 — Immutable, idempotent snapshot

```bash
php artisan tinker
>>> $svc = app(\Modules\Commission\App\Contracts\CommissionServiceInterface::class);
>>> $svc->calculate($orderItemId);
>>> $svc->calculate($orderItemId); // called again
# Expect: exactly one order_item_commissions row for this order item — verify via DB::table('order_item_commissions')->where('order_item_id', $orderItemId)->count() === 1
```

## REQ-057-003 — Refund clawback

```bash
curl -X POST /api/tenant/v1/commission-adjustments \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"vendor_id": 7, "amount": -5.00, "reason": "Refund clawback test"}'
# Expect: 201; the original order_item_commissions row for the refunded line
# is unchanged — verify via GET /api/tenant/v1/commissions/{id} before and after.
```

## REQ-057-005 — Vendor scoping

```bash
curl /api/vendor/v1/commissions -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 1"
# Expect: only this vendor's own order_item_commissions rows, current tenant only.

curl /api/vendor/v1/commissions/{another-vendors-commission-id} -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 1"
# Expect: 404, not 403.
```

## Regression check

```bash
php artisan test Modules/Commission/tests/Feature/
```
