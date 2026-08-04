# Quickstart: Verifying the Refund Implementation

> **Walkthrough mode (2026-08-04):** per `prompt.md`, do **not** run migrations,
> queue workers, or the test suite in the implement session. Use these curls
> after a human migrates and boots the stack, or treat them as expected
> contracts while code-reviewing.

## REQ-052-001 — Amount validation

```bash
curl -X POST /api/tenant/v1/orders/42/refunds \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"lines": [{"order_item_id": 1, "quantity": 1}], "amount": "9999.00", "method": "gateway", "reason": "damaged"}'
# Expect: 422 — exceeds captured amount / line balances minus in-flight refunds.
```

## REQ-052-002 — Kind-aware confirmation

### Online (Paymob)

```bash
curl -X POST /api/tenant/v1/orders/42/refunds \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"lines": [...], "amount": "10.00", "method": "gateway", "reason": "damaged"}'
# Expect: 201, refund status "pending" — even if the gateway call
# synchronously reported success. Terminal state only via webhook → markSucceeded.

curl /api/tenant/v1/refunds/<id> -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect: status "succeeded" only after Payment's webhook routed refund.*
```

### Manual (COD / bank_transfer)

```bash
# Same create → status "manual_pending", no gateway.refund() call.
curl -X POST /api/tenant/v1/refunds/<id>/settle \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"comment": "cash returned to customer"}'
# Expect: 200, status "succeeded", settled_at + settled_by set.
```

## REQ-052-003 — Vendor scoping

```bash
curl /api/vendor/v1/refunds -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-ID: 1"
# Expect: only refunds touching this vendor's order items
# (ownership via order_items.product_id → products.vendor_id). Cross-vendor → 404.
```

## REQ-052-005 — Wallet method degrades cleanly

```bash
curl -X POST /api/tenant/v1/orders/42/refunds \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"lines": [...], "amount": "10.00", "method": "wallet", "reason": "goodwill"}'
# Expect: passes validation, then 503 "feature unavailable" — NOT 422, NOT 500.
```

## REQ-052-008 — Preview

```bash
curl -X POST /api/tenant/v1/orders/42/refunds/preview \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"lines": [...], "amount": "10.00"}'
# Expect: balances + payment legs with kind online|manual; no DB writes.
# A following initiate() must match the previewed leg amounts.
```
