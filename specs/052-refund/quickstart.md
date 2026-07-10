# Quickstart: Verifying the Refund Implementation

## REQ-052-001 — Amount validation

```bash
curl -X POST /api/tenant/v1/orders/42/refunds \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"items": [{"order_item_id": 1, "quantity": 1, "amount": "9999.00"}], "method": "gateway", "reason": "damaged"}'
# Expect: 422 — exceeds captured amount minus prior refunds.
```

## REQ-052-002 — Webhook-only state change

```bash
curl -X POST /api/tenant/v1/orders/42/refunds \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"items": [...], "method": "gateway", "reason": "damaged"}'
# Expect: 201, refund status "pending" — even though the gateway call
# synchronously "succeeded."

# Only after Payment's webhook confirms:
curl /api/tenant/v1/refunds/<id> -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect: status "succeeded" only now.
```

## REQ-052-003 — Vendor scoping

```bash
curl /api/vendor/v1/refunds -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 1"
# Expect: only refunds touching this vendor's own order items.
```

## REQ-052-005 — Wallet method degrades cleanly

```bash
curl -X POST /api/tenant/v1/orders/42/refunds \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"items": [...], "method": "wallet", "reason": "goodwill"}'
# Expect: passes validation, then a clean "feature unavailable" error from
# the service layer — NOT a 422 validation error, NOT a 500.
```

## Regression check

```bash
php artisan test Modules/Refund/tests/Feature/
```
