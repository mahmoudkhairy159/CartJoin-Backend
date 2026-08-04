# Quickstart: OrderReturn

> Rebuilt 2026-08-04. Every scenario below is exercised by a feature test in
> `Modules/OrderReturn/tests/Feature`.

## Prerequisites

A delivered, paid order in a tenant: `orders` + `order_items`, a `paid`
`payments` row, and either a `shipments` row with `delivered_at` or an
`order_status_history` row transitioning to `delivered`.

```bash
php artisan module:migrate OrderReturn
```

## Scenario 1 — eligibility (US1)

```
GET /api/user/v1/orders/{order}/return-eligibility
```

Expect `eligible: true` with `delivered_at`, `window_days`, `expires_at`.
Move the delivery date back beyond the window → `window_expired`. Flip the
product's `is_returnable` → `product_not_returnable` on that line only.
Remove the delivery evidence → `order_not_delivered`.

## Scenario 2 — preview then create (US1/US2)

```
POST /api/user/v1/orders/{order}/returns/preview   {"lines":[{"order_item_id":1,"quantity":1}]}
POST /api/user/v1/orders/{order}/returns           {"lines":[{"order_item_id":1,"quantity":1}],"reason":"damaged"}
```

The preview writes nothing. The create returns a `pending` return with a
`{TENANT_CODE}-RTN-{YYYYMM}-{SEQ}` number and one `return_status_history` row.
Re-requesting the same unit → `quantity_exceeds_available`.

## Scenario 3 — approve, ship back, receive (US2/US8)

```
POST /api/tenant/v1/returns/{id}/approve
POST /api/user/v1/returns/{id}/shipment        {"carrier":"DHL","tracking_number":"X1"}
POST /api/tenant/v1/returns/{id}/mark-received {"items":[{"return_item_id":1,"quantity_received":1,"condition":2,"restock":true}]}
```

`pending → approved → received`, three history rows, `received_at` stamped on
both the request and the shipment. `POST .../restock` before `mark-received`
→ 422 invalid transition.

## Scenario 4 — vendor inspection is advisory (US3)

```
POST /api/vendor/v1/returns/{id}/inspect   X-Tenant-ID: <tenant>
  {"items":[{"return_item_id":1,"condition":3,"restock":false,"vendor_recommendation":2}]}
```

Line updated; `ReturnRequest.status` unchanged. The same call from another
vendor, or with another tenant's `X-Tenant-ID`, → 404.

## Scenario 5 — restock (US4)

```
POST /api/tenant/v1/returns/{id}/restock
```

Only `condition IN (new,good)` + `restock=true` + `quantity_received > 0`
lines raise `inventory_balances.on_hand`; each writes one
`inventory_movements` row of type `return` referencing the `ReturnItem`.
Calling it twice does not double-credit.

## Scenario 6 — refund (US5)

```
POST /api/tenant/v1/returns/{id}/refund   {"method":1}
```

Refund rows are created by `Modules/Refund` for exactly the inspected
quantities. Sending `amount` → 422. A COD/manual gateway yields
`manual_pending` legs and the return stays `restocked` until they settle.

## Regression check

```bash
php artisan test --testsuite=OrderReturn
php artisan test --testsuite=Inventory
php artisan test --testsuite=Refund
```
