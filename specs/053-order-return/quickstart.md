# Quickstart: Verifying the OrderReturn Implementation

## REQ-053-001 — Eligibility

```bash
curl /api/user/v1/orders/42/return-eligibility -H "Authorization: Bearer <user-jwt>"
# Order delivered beyond the return window: expect a specific ineligibility
# reason, not a generic rejection.
```

## REQ-053-002/003 — State machine and vendor advisory-only authority

```bash
curl -X POST /api/vendor/v1/returns/7/approve -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 1"
# Expect: 200, but GET the return afterward — status is still "pending",
# only a vendor recommendation was recorded.

curl -X POST /api/tenant/v1/returns/7/approve -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect: 200, status now actually "approved".
```

## REQ-053-004 — Restock only good, restock=true items

```bash
curl -X POST /api/tenant/v1/returns/7/restock -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect: only items with condition in (new, good) and restock=true
# increased Inventory's on_hand — verify via GET /api/tenant/v1/inventory/balances.
```

## REQ-053-005 — Refund trigger

```bash
curl -X POST /api/tenant/v1/returns/7/refund \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"method": "original_payment"}'
# Expect: calls Refund's RefundServiceInterface::initiate() with the
# inspected (not originally-requested) amount.
```

## Regression check

```bash
php artisan test Modules/OrderReturn/tests/Feature/
php artisan test Modules/Inventory/tests/Feature/ReservationEngineTest.php
# Confirm the restock call doesn't regress Inventory's own reservation engine tests.
```
